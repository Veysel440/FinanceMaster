<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Models\GoalContribution;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Insights\GoalForecast;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Hedefler: liste, hedef sayfası, katkı, otomatik birikim, geri alma, yetki. */
class GoalPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
    }

    private function goal(string $target = '12000', string $end = '2027-12-31', ?User $owner = null): Goal
    {
        $this->actingAs($owner ?? $this->user)->post('/goals', [
            '_once' => Str::random(40), 'title' => 'Tatil', 'target_amount' => $target, 'end_date' => $end,
        ]);

        return Goal::latest('id')->firstOrFail();
    }

    private function contribute(Goal $goal, string $amount, string $kind = 'deposit', ?string $token = null): TestResponse
    {
        return $this->actingAs($this->user)->from('/goals/'.$goal->id)->post('/goals/'.$goal->id.'/katki', [
            '_once' => $token ?? Str::random(40), 'kind' => $kind, 'amount' => $amount, 'date' => '2026-12-10',
        ]);
    }

    public function test_list_does_not_query_once_per_goal_without_contributions(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/goals')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->goal();
        $count();
        $one = $count();
        $this->goal();
        $this->goal();

        $this->assertSame($one, $count());
    }

    // --- Tahmin ---

    public function test_forecast_uses_ceiling_months_and_compares_with_deadline(): void
    {
        $today = CarbonImmutable::parse('2026-12-10');
        // 1000 kalan, ayda 300 → 4 ay (3,33 tavan) → Nisan 2027; son tarih Haziran → 2 ay önce.
        $f = GoalForecast::of(100000, 30000, $today, CarbonImmutable::parse('2027-06-30'));
        $this->assertSame(['ok', 4, '2027-04', 2], [$f['state'], $f['months'], $f['finish']->format('Y-m'), $f['slack']]);

        $late = GoalForecast::of(100000, 30000, $today, CarbonImmutable::parse('2027-02-01'));
        $this->assertSame(-2, $late['slack']);
        $this->assertSame(3, GoalForecast::of(90000, 30000, $today, $today)['months'], 'Tam bölünen tavan almaz');

        $this->assertSame('done', GoalForecast::of(0, 1, $today, $today)['state']);
        $this->assertSame('none', GoalForecast::of(5, 0, $today, $today)['state']);
        $this->assertSame('too_long', GoalForecast::of(PHP_INT_MAX, 1, $today, $today)['state']);
    }

    // --- Liste ve form ---

    public function test_goal_is_created_once_with_opening_amount(): void
    {
        $token = Str::random(40);
        $data = ['_once' => $token, 'title' => 'Acil fon', 'target_amount' => '50.000', 'current_amount' => '1.250,50', 'end_date' => '2027-06-30'];

        $this->actingAs($this->user)->post('/goals', $data)->assertRedirect();
        $this->actingAs($this->user)->post('/goals', $data)->assertSessionHas('status', __('web.forms.alreadySaved'));

        $goal = Goal::sole();
        $this->assertSame(5000000, $goal->target_amount->minor);
        $this->assertSame(125050, $goal->current_amount->minor);
        $this->assertTrue(GoalContribution::sole()->is_opening);
    }

    public function test_list_shows_progress_needed_and_forecast(): void
    {
        $goal = $this->goal('1200', '2027-12-31');
        $this->contribute($goal, '300');

        $this->actingAs($this->user)->get('/goals')->assertOk()
            ->assertSee('Tatil')
            ->assertSee('aria-valuenow="25"', false)
            // Son 3 ayda 300 → ayda 100; 900 kalan → 9 ay → Eylül 2027; son tarih Aralık → 3 ay önce.
            ->assertSee(__('web.goals.forecast.ok', ['month' => 'Eylül 2027']))
            ->assertSee(trans_choice('web.goals.forecast.early', 3, ['count' => 3]));
    }

    public function test_edit_changes_target_but_not_the_saved_amount(): void
    {
        $goal = $this->goal('1000');
        $this->contribute($goal, '100');

        $this->actingAs($this->user)->get('/goals?duzenle='.$goal->id)->assertOk()->assertSee('value="1000,00"', false);
        $this->actingAs($this->user)->put('/goals/'.$goal->id, ['title' => 'Yaz tatili', 'target_amount' => '2.000', 'end_date' => '2027-08-01', 'current_amount' => '999'])
            ->assertSessionHasErrors('current_amount');
        $this->actingAs($this->user)->put('/goals/'.$goal->id, ['title' => 'Yaz tatili', 'target_amount' => '2.000', 'end_date' => '2027-08-01'])
            ->assertRedirect('/goals');

        $fresh = $goal->fresh();
        $this->assertSame(['Yaz tatili', 200000, 10000], [$fresh->title, $fresh->target_amount->minor, $fresh->current_amount->minor]);
    }

    public function test_goal_with_history_is_archived_and_restored(): void
    {
        $empty = $this->goal();
        $this->actingAs($this->user)->delete('/goals/'.$empty->id)->assertSessionHas('status', __('goals.toast.deleted'));
        $this->assertModelMissing($empty);

        $goal = $this->goal();
        $this->contribute($goal, '50');
        $this->actingAs($this->user)->delete('/goals/'.$goal->id)->assertSessionHas('status', __('goals.toast.archived'));
        $this->assertNotNull($goal->fresh()->archived_at);

        // Arşivdeki hedefe katkı: form hatası, 409 sayfası değil.
        $this->contribute($goal, '10')->assertRedirect('/goals/'.$goal->id)->assertSessionHasErrors('form');
        $this->actingAs($this->user)->get('/goals/'.$goal->id)->assertOk()
            ->assertSee(__('web.goals.archivedNote'))->assertDontSee('name="kind"', false);

        $this->actingAs($this->user)->post('/goals/'.$goal->id.'/restore')->assertRedirect('/goals/'.$goal->id);
        $this->assertNull($goal->fresh()->archived_at);
    }

    // --- Katkılar ---

    public function test_deposit_and_withdraw_with_local_amounts(): void
    {
        $goal = $this->goal();

        $this->contribute($goal, '1.000,25')->assertSessionHas('status', __('goals.contribution.added'));
        $this->contribute($goal, '250', 'withdraw')->assertSessionHas('status', __('goals.contribution.withdrawn'));

        $this->assertSame(75025, $goal->fresh()->current_amount->minor);
        $this->assertSame([100025, -25000], GoalContribution::orderBy('id')->pluck('amount_minor')->all());
    }

    public function test_withdrawing_more_than_saved_is_refused(): void
    {
        $goal = $this->goal();
        $this->contribute($goal, '100');

        $this->contribute($goal, '100,01', 'withdraw')->assertSessionHasErrors('amount');
        $this->assertSame(10000, $goal->fresh()->current_amount->minor);
    }

    public function test_double_submitted_contribution_counts_once(): void
    {
        $goal = $this->goal();
        $token = Str::random(40);

        $this->contribute($goal, '500', 'deposit', $token);
        $this->contribute($goal, '500', 'deposit', $token)->assertSessionHas('status', __('web.forms.alreadySaved'));

        $this->assertSame(50000, $goal->fresh()->current_amount->minor);
    }

    public function test_future_dated_or_zero_contribution_is_refused(): void
    {
        $goal = $this->goal();

        $this->actingAs($this->user)->from('/goals/'.$goal->id)->post('/goals/'.$goal->id.'/katki', ['_once' => Str::random(40), 'kind' => 'deposit', 'amount' => '10', 'date' => '2026-12-11'])
            ->assertSessionHasErrors('date');
        $this->contribute($goal, '0')->assertSessionHasErrors('amount');
        $this->assertSame(0, GoalContribution::count());
    }

    public function test_contribution_is_deleted(): void
    {
        $goal = $this->goal();
        $this->contribute($goal, '40');

        $this->actingAs($this->user)->delete('/goals/'.$goal->id.'/katki/'.GoalContribution::sole()->id)
            ->assertRedirect('/goals/'.$goal->id);
        $this->assertSame(0, $goal->fresh()->current_amount->minor);
    }

    // --- Otomatik birikim ---

    /** Tamamlanmış hedefte bölümün yalnız başlığı kalıyordu. */
    public function test_finished_goal_without_a_plan_has_no_autosave_section(): void
    {
        $goal = $this->goal('1000');
        $this->actingAs($this->user)->get('/goals/'.$goal->id)->assertOk()->assertSee('otomatik-baslik', false);

        $this->contribute($goal, '1000');
        $this->actingAs($this->user)->get('/goals/'.$goal->id)->assertOk()->assertDontSee('otomatik-baslik', false);
    }

    public function test_autosave_plan_is_saved_paused_resumed_and_removed(): void
    {
        $goal = $this->goal();

        $this->actingAs($this->user)->put('/goals/'.$goal->id.'/otomatik', ['mode' => 'percent', 'percent' => '12,5', 'day' => '15'])
            ->assertSessionHas('status', __('goals.autosave.saved'));
        $plan = GoalAutosave::sole();
        $this->assertSame([1250, 15, null], [$plan->percent_bp, $plan->day, $plan->paused_at]);

        $this->actingAs($this->user)->get('/goals/'.$goal->id)->assertOk()->assertSee("gelirin %12,5'i")->assertSee('value="12,5"', false);

        $this->actingAs($this->user)->put('/goals/'.$goal->id.'/otomatik', ['mode' => 'percent', 'percent' => '12,5', 'day' => '15', 'paused' => '1'])
            ->assertSessionHas('status', __('goals.autosave.pausedToast'));
        $this->assertNotNull($plan->fresh()->paused_at);

        $this->actingAs($this->user)->put('/goals/'.$goal->id.'/otomatik', ['mode' => 'percent', 'percent' => '12,5', 'day' => '15', 'resume' => '1'])
            ->assertSessionHas('status', __('goals.autosave.resumed'));
        $this->assertNull($plan->fresh()->paused_at);

        $this->actingAs($this->user)->delete('/goals/'.$goal->id.'/otomatik')->assertSessionHas('status', __('goals.autosave.removed'));
        $this->assertSame(0, GoalAutosave::count());
    }

    public function test_privacy_mode_keeps_the_saved_autosave_amount_without_printing_it(): void
    {
        $goal = $this->goal('50000');
        $url = '/goals/'.$goal->id.'/otomatik';
        $this->actingAs($this->user)->put($url, ['mode' => 'fixed', 'amount' => '765,43', 'day' => '15'])->assertSessionHasNoErrors();

        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/goals/'.$goal->id)->assertOk()->assertSee(__('goals.autosave.keepHint'))->getContent();
        $this->assertStringNotContainsString('765', $html);

        $this->put($url, ['mode' => 'fixed', 'day' => '15', 'paused' => '1'])->assertSessionHas('status', __('goals.autosave.pausedToast'));
        $this->put($url, ['mode' => 'fixed', 'amount' => '', 'day' => '20'])->assertSessionHasNoErrors();
        $this->assertSame([76543, 20], [GoalAutosave::sole()->amount_minor, GoalAutosave::sole()->day]);

        // Gizlilik modu kapalıyken tutar zorunludur.
        $this->withCookie('privacy', 'off')->put($url, ['mode' => 'fixed', 'amount' => '', 'day' => '15'])->assertSessionHasErrors('amount', null, 'autosave');
    }

    public function test_autosave_accounts_must_be_own(): void
    {
        $goal = $this->goal();
        $mine = Account::factory()->create(['user_id' => $this->user->id]);
        $foreign = Account::factory()->create();

        $this->actingAs($this->user)->from('/goals/'.$goal->id)->put('/goals/'.$goal->id.'/otomatik', [
            'mode' => 'fixed', 'amount' => '100', 'day' => '1', 'from_account_id' => $mine->id, 'to_account_id' => $foreign->id,
        ])->assertSessionHasErrors('to_account_id', null, 'autosave');
        $this->assertSame(0, GoalAutosave::count());
    }

    public function test_contribution_and_autosave_forms_do_not_share_errors_or_input(): void
    {
        $goal = $this->goal();

        // Otomatik birikim formu hatalı: hata ve girdi yalnızca o formda.
        $this->actingAs($this->user)->from('/goals/'.$goal->id)->put('/goals/'.$goal->id.'/otomatik', ['_form' => 'otomatik', 'mode' => 'fixed', 'amount' => '777,77x', 'day' => '1']);
        $html = $this->followingRedirects()->actingAs($this->user)->get('/goals/'.$goal->id)->getContent();
        $this->assertSame(1, substr_count($html, 'value="777,77x"'), 'Hatalı tutar yalnızca otomatik birikim alanında');
        $this->assertStringContainsString('id="otomatik-amount-hata"', $html);
        $this->assertStringNotContainsString('id="alan-amount-hata"', $html);
        $this->assertSame(1, substr_count($html, 'id="alan-amount"'));
        $this->assertSame(1, substr_count($html, 'id="otomatik-amount"'));
    }

    public function test_service_rule_errors_land_in_the_autosave_form(): void
    {
        $goal = $this->goal();
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $try = Account::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->from('/goals/'.$goal->id)->put('/goals/'.$goal->id.'/otomatik', [
            'mode' => 'fixed', 'amount' => '10', 'day' => '1', 'from_account_id' => $usd->id, 'to_account_id' => $try->id,
        ])->assertSessionHasErrors('from_account_id', null, 'autosave');
        $this->assertSame(0, GoalAutosave::count());
    }

    public function test_autosave_run_is_reversed_from_the_goal_page(): void
    {
        $from = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '5000']);
        $to = Account::factory()->create(['user_id' => $this->user->id]);
        $goal = $this->goal();
        $this->actingAs($this->user)->put('/goals/'.$goal->id.'/otomatik', [
            'mode' => 'fixed', 'amount' => '1.500', 'day' => '15', 'from_account_id' => $from->id, 'to_account_id' => $to->id,
        ])->assertSessionHasNoErrors();
        $this->travelTo('2026-12-15 06:00:00');
        $this->artisan('finance:run-goal-autosaves')->assertSuccessful();

        $run = GoalAutosaveRun::sole();
        $this->assertSame(150000, $goal->fresh()->current_amount->minor);
        $this->assertSame(1, Transfer::count());

        $page = $this->actingAs($this->user)->get('/goals/'.$goal->id)->assertOk()
            ->assertSee(__('web.goals.runStatus.saved'))
            ->assertSee(route('goals.autosave.reverse', [$goal->id, $run->id]), false);
        // Otomatik birikimden gelen katkının silme düğmesi yok.
        $page->assertDontSee(route('goals.contributions.destroy', [$goal->id, $run->goal_contribution_id]), false);

        // Doğrudan silme denemesi: form hatası.
        $this->actingAs($this->user)->from('/goals/'.$goal->id)->delete('/goals/'.$goal->id.'/katki/'.$run->goal_contribution_id)->assertSessionHasErrors('form');

        $this->actingAs($this->user)->post('/goals/'.$goal->id.'/otomatik/'.$run->id.'/geri-al')->assertSessionHas('status', __('goals.contribution.reversed'));
        $this->assertSame(0, $goal->fresh()->current_amount->minor);
        $this->assertSame(0, Transfer::count());

        // İkinci geri alma: form hatası, para iki kez geri dönmez.
        $this->actingAs($this->user)->from('/goals/'.$goal->id)->post('/goals/'.$goal->id.'/otomatik/'.$run->id.'/geri-al')->assertSessionHasErrors('form');
        $this->actingAs($this->user)->get('/goals/'.$goal->id)->assertSee(__('web.goals.runStatus.reversed'));
    }

    // --- Yetki ---

    public function test_someone_elses_goal_looks_missing(): void
    {
        $owner = User::factory()->create(['currency' => 'TRY']);
        $theirs = $this->goal('500', '2027-12-31', $owner);
        $this->actingAs($this->user);

        $this->get('/goals/'.$theirs->id)->assertNotFound();
        $this->put('/goals/'.$theirs->id, ['title' => 'x', 'target_amount' => '1', 'end_date' => '2027-01-01'])->assertNotFound();
        $this->delete('/goals/'.$theirs->id)->assertNotFound();
        $this->post('/goals/'.$theirs->id.'/katki', ['_once' => Str::random(40), 'kind' => 'deposit', 'amount' => '1', 'date' => '2026-12-10'])->assertNotFound();
        $this->put('/goals/'.$theirs->id.'/otomatik', ['mode' => 'fixed', 'amount' => '1', 'day' => '1'])->assertNotFound();
        $this->get('/goals')->assertDontSee('/goals/'.$theirs->id.'"', false);
        $this->assertSame('Tatil', $theirs->fresh()->title);
        $this->assertSame(0, GoalContribution::count());
    }

    public function test_contribution_of_another_goal_cannot_be_deleted_through_mine(): void
    {
        $owner = User::factory()->create(['currency' => 'TRY']);
        $theirs = $this->goal('500', '2027-12-31', $owner);
        $this->actingAs($owner)->post('/goals/'.$theirs->id.'/katki', ['_once' => Str::random(40), 'kind' => 'deposit', 'amount' => '5', 'date' => '2026-12-10']);
        $mine = $this->goal();

        $this->actingAs($this->user)->delete('/goals/'.$mine->id.'/katki/'.GoalContribution::sole()->id)->assertNotFound();
        $this->assertSame(500, $theirs->fresh()->current_amount->minor);
    }

    public function test_list_query_count_does_not_grow_with_goals(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/goals')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->contribute($this->goal(), '10');
        $few = $count();
        for ($i = 0; $i < 6; $i++) {
            $this->contribute($this->goal(), '10');
        }

        $this->assertSame($few, $count());
    }

    public function test_privacy_mode_hides_amounts_and_forecast(): void
    {
        $goal = $this->goal('4321,98');
        $this->contribute($goal, '1234,56');

        foreach (['/goals', '/goals/'.$goal->id] as $url) {
            $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get($url)->assertOk()->getContent();
            foreach (['4.321,98', '1.234,56', '3.087,42', 'tamamlanır'] as $secret) {
                $this->assertStringNotContainsString($secret, $html, $url);
            }
        }
    }

    public function test_user_text_is_escaped(): void
    {
        $goal = $this->goal();
        $goal->update(['title' => '<script>alert(1)</script>']);
        $this->actingAs($this->user)->post('/goals/'.$goal->id.'/katki', ['_once' => Str::random(40), 'kind' => 'deposit', 'amount' => '1', 'date' => '2026-12-10', 'note' => '<img src=x>']);

        foreach (['/goals', '/goals/'.$goal->id] as $url) {
            $html = $this->actingAs($this->user)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
            $this->assertStringNotContainsString('<img src=x>', $html);
        }
    }
}
