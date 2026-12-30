<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Insights\RecurringOutlook;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Düzenli işlemler: ileriye bakış, kurallar, öneriler, yetki. */
class RecurringPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $rent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'opening_balance' => '0']);
        $this->rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
    }

    /** @param  array<string, mixed>  $overrides */
    private function create(array $overrides = [], ?string $token = null): TestResponse
    {
        return $this->actingAs($this->user)->from('/recurring')->post('/recurring', [
            '_once' => $token ?? Str::random(40), 'type' => 'expense', 'account_id' => $this->bank->id,
            'category_id' => $this->rent->id, 'amount' => '12.500', 'description' => 'Ev kirası',
            'frequency' => 'monthly', 'interval' => '1', 'start_date' => '2026-12-15', 'end_date' => '', ...$overrides,
        ]);
    }

    private function pay(string $description, string $amount, string $date): void
    {
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->rent->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date, 'description' => $description,
        ]);
    }

    private function netflix(): string
    {
        foreach (['2026-09-05', '2026-10-05', '2026-11-05', '2026-12-05'] as $d) {
            $this->pay('Netflix', '199.99', $d);
        }

        return $this->actingAs($this->user)->getJson('/api/v1/recurring-rules/suggestions')->json('data.0.key');
    }

    // --- İleriye bakış ---

    public function test_outlook_counts_real_occurrences_per_month(): void
    {
        $today = CarbonImmutable::parse('2026-12-10');
        $weekly = new RecurringRule(['type' => 'expense', 'amount' => '100', 'frequency' => 'weekly', 'interval' => 2, 'start_date' => '2026-12-11']);
        $weekly->forceFill(['currency' => 'TRY', 'occurrence_count' => 0, 'next_run_on' => '2026-12-11']);
        $salary = new RecurringRule(['type' => 'income', 'amount' => '50000', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-11-01']);
        $salary->forceFill(['currency' => 'TRY', 'occurrence_count' => 2, 'next_run_on' => '2027-01-01']);
        $paused = new RecurringRule(['type' => 'expense', 'amount' => '999', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-12-20', 'paused_at' => now()]);
        $paused->forceFill(['currency' => 'TRY', 'occurrence_count' => 0, 'next_run_on' => '2026-12-20']);

        $o = RecurringOutlook::of([$weekly, $salary, $paused], $today)['TRY'];

        // İki haftada bir: 11 ve 25 Aralık; 8 ve 22 Ocak.
        $this->assertSame(['income' => 0, 'expense' => 20000, 'count' => 2], $o['thisMonth']);
        $this->assertSame(['income' => 5000000, 'expense' => 20000, 'count' => 3], $o['nextMonth']);
        // 100 × 52 ÷ 24 = 216,66 → 216,66 aşağı yuvarlanır; durdurulan yok.
        $this->assertSame(['income' => 5000000, 'expense' => 21666], $o['monthly']);
    }

    public function test_api_returns_the_same_outlook_per_currency(): void
    {
        $this->create();
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD', 'opening_balance' => '0']);
        $this->create(['account_id' => $usd->id, 'amount' => '20', 'description' => 'Alan adı', 'frequency' => 'yearly', 'start_date' => '2027-01-05']);
        $this->create(['amount' => '999', 'description' => 'Duran', 'start_date' => '2026-12-20']);
        RecurringRule::where('description', 'Duran')->update(['paused_at' => now()]);

        $this->actingAs($this->user)->getJson('/api/v1/recurring-rules')->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('meta.outlook', [
            [
                'currency' => 'TRY',
                'this_month' => ['income' => '0.00', 'expense' => '12500.00', 'count' => 1],
                'next_month' => ['income' => '0.00', 'expense' => '12500.00', 'count' => 1],
                'monthly' => ['income' => '0.00', 'expense' => '12500.00'],
            ],
            [
                'currency' => 'USD',
                'this_month' => ['income' => '0.00', 'expense' => '0.00', 'count' => 0],
                'next_month' => ['income' => '0.00', 'expense' => '20.00', 'count' => 1],
                'monthly' => ['income' => '0.00', 'expense' => '1.66'],
            ],
        ]);
        $this->actingAs(User::factory()->create())->getJson('/api/v1/recurring-rules')->assertOk()->assertJsonPath('meta.outlook', []);
    }

    public function test_page_shows_rules_and_outlook(): void
    {
        $this->create();

        $this->actingAs($this->user)->get('/recurring')->assertOk()
            ->assertSee('Ev kirası')
            ->assertSee(__('recurring.list.next', ['date' => '15 Aralık 2026']))
            ->assertSee(__('recurring.list.monthlyLoad', ['amount' => '₺12.500,00']))
            ->assertSee(trans_choice('web.recurring.outlookCount', 1, ['count' => 1]));
    }

    // --- Kurallar ---

    public function test_rule_is_created_once_and_past_start_backfills(): void
    {
        $token = Str::random(40);
        $this->create(['start_date' => '2026-10-10'], $token)->assertSessionHas('status', __('recurring.toast.createdWithBackfill', ['count' => 2]));
        $this->create(['start_date' => '2026-10-10'], $token)->assertSessionHas('status', __('web.forms.alreadySaved'));

        $rule = RecurringRule::sole();
        $this->assertSame(1250000, $rule->amount->minor);
        // 10 Ekim, 10 Kasım, 10 Aralık (bugün) yazıldı.
        $this->assertSame(3, Transaction::where('recurring_rule_id', $rule->id)->count());
    }

    public function test_edit_keeps_the_schedule(): void
    {
        $this->create();
        $rule = RecurringRule::sole();

        $this->actingAs($this->user)->get('/recurring?duzenle='.$rule->id)->assertOk()
            ->assertSee(__('recurring.form.scheduleLocked'))->assertDontSee('name="frequency"', false);

        $this->actingAs($this->user)->put('/recurring/'.$rule->id, [
            'type' => 'expense', 'account_id' => $this->bank->id, 'category_id' => $this->rent->id,
            'amount' => '13.000,50', 'description' => 'Kira', 'end_date' => '2027-06-30', 'frequency' => 'weekly', 'start_date' => '2026-01-01',
        ])->assertRedirect('/recurring');

        $fresh = $rule->fresh();
        $this->assertSame([1300050, 'monthly', '2026-12-15', '2027-06-30'], [$fresh->amount->minor, $fresh->frequency, $fresh->start_date->toDateString(), $fresh->end_date->toDateString()]);
    }

    public function test_end_date_before_start_is_refused(): void
    {
        $this->create();
        $rule = RecurringRule::sole();

        $this->actingAs($this->user)->from('/recurring')->put('/recurring/'.$rule->id, [
            'type' => 'expense', 'account_id' => $this->bank->id, 'category_id' => $this->rent->id, 'amount' => '1', 'end_date' => '2026-12-01',
        ])->assertSessionHasErrors('end_date');
    }

    public function test_pause_and_resume_skip_missed_occurrences(): void
    {
        $this->create();
        $rule = RecurringRule::sole();

        $this->actingAs($this->user)->post('/recurring/'.$rule->id.'/durum', ['paused' => '1'])->assertSessionHas('status', __('recurring.toast.paused'));
        $this->assertTrue($rule->fresh()->isPaused());

        $this->travelTo('2027-01-20 10:00:00');
        $this->actingAs($this->user)->post('/recurring/'.$rule->id.'/durum', ['paused' => '0'])->assertSessionHas('status', __('recurring.toast.resumed'));
        $fresh = $rule->fresh();
        $this->assertFalse($fresh->isPaused());
        $this->assertSame('2027-02-15', $fresh->next_run_on->toDateString());
        $this->assertSame(0, Transaction::count());

        $this->actingAs($this->user)->from('/recurring')->post('/recurring/'.$rule->id.'/durum', ['paused' => 'belki'])->assertSessionHasErrors('paused');
    }

    public function test_deleting_keeps_written_transactions(): void
    {
        $this->create(['start_date' => '2026-12-10']);
        $rule = RecurringRule::sole();

        $this->actingAs($this->user)->delete('/recurring/'.$rule->id)->assertSessionHas('status', __('recurring.toast.deleted'));
        $this->assertModelMissing($rule);
        $this->assertSame(1, Transaction::count());
    }

    public function test_foreign_account_or_category_is_refused(): void
    {
        $foreignAccount = Account::factory()->create();
        $foreignCategory = Category::factory()->create();

        $this->create(['account_id' => $foreignAccount->id])->assertSessionHasErrors('account_id');
        $this->create(['category_id' => $foreignCategory->id])->assertSessionHasErrors('category_id');
        $this->assertSame(0, RecurringRule::count());
    }

    // --- Öneriler ---

    public function test_suggestion_is_listed_and_accepted_once(): void
    {
        $key = $this->netflix();

        $this->actingAs($this->user)->get('/recurring')->assertOk()
            ->assertSee('id="oneriler"', false)->assertSee('Netflix')->assertSee('₺199,99');

        $this->actingAs($this->user)->post('/recurring/oneri/'.$key.'/ekle')->assertRedirect('/recurring')->assertSessionHasNoErrors();
        $rule = RecurringRule::sole();
        $this->assertSame([19999, 'monthly', '2027-01-05'], [$rule->amount->minor, $rule->frequency, $rule->start_date->toDateString()]);

        // İkinci tık: seri artık kapsanıyor; ikinci kural açılmaz.
        $this->actingAs($this->user)->from('/recurring')->post('/recurring/oneri/'.$key.'/ekle')->assertSessionHasErrors('form');
        $this->assertSame(1, RecurringRule::count());
        $this->actingAs($this->user)->get('/recurring')->assertDontSee('id="oneriler"', false);
    }

    public function test_suggestion_prefills_the_form(): void
    {
        $key = $this->netflix();

        $this->actingAs($this->user)->get('/recurring?oneri='.$key)->assertOk()
            ->assertSee(__('recurring.suggestions.filled'))
            ->assertSee('value="199,99"', false)
            ->assertSee('value="2027-01-05"', false);
        // Bozuk anahtar sessizce yok sayılır.
        $this->actingAs($this->user)->get('/recurring?oneri=../../x')->assertOk()->assertDontSee(__('recurring.suggestions.filled'));
    }

    public function test_dismissed_suggestion_disappears(): void
    {
        $key = $this->netflix();

        $this->actingAs($this->user)->post('/recurring/oneri/'.$key.'/gizle')->assertSessionHas('status', __('recurring.suggestions.dismissed'));
        $this->actingAs($this->user)->get('/recurring')->assertDontSee('id="oneriler"', false);
        $this->actingAs($this->user)->from('/recurring')->post('/recurring/oneri/'.$key.'/ekle')->assertSessionHasErrors('form');
        $this->assertSame(0, RecurringRule::count());
    }

    public function test_someone_elses_suggestion_key_is_useless(): void
    {
        $key = $this->netflix();
        $other = User::factory()->create();

        $this->actingAs($other)->from('/recurring')->post('/recurring/oneri/'.$key.'/ekle')->assertSessionHasErrors('form');
        $this->actingAs($other)->from('/recurring')->post('/recurring/oneri/'.$key.'/gizle')->assertSessionHasErrors('form');
        $this->assertSame(0, RecurringRule::count());
        $this->assertSame(0, DB::table('recurring_suggestion_notices')->whereNotNull('dismissed_at')->count());
    }

    // --- Yetki, gizlilik, kaçış, sorgu sayısı ---

    public function test_someone_elses_rule_looks_missing(): void
    {
        $owner = User::factory()->create();
        $theirs = RecurringRule::create([
            'user_id' => $owner->id, 'account_id' => Account::factory()->create(['user_id' => $owner->id])->id,
            'category_id' => Category::factory()->create(['user_id' => $owner->id])->id, 'type' => 'expense',
            'amount' => '50', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2027-01-01',
        ]);
        $this->actingAs($this->user);

        $this->put('/recurring/'.$theirs->id, ['amount' => '1'])->assertNotFound();
        $this->post('/recurring/'.$theirs->id.'/durum', ['paused' => '1'])->assertNotFound();
        $this->delete('/recurring/'.$theirs->id)->assertNotFound();
        $this->get('/recurring?duzenle='.$theirs->id)->assertOk()->assertDontSee(__('recurring.form.editTitle'));
        $this->assertModelExists($theirs);
        $this->assertNull($theirs->fresh()->paused_at);
    }

    public function test_privacy_mode_hides_amounts(): void
    {
        $this->create(['amount' => '4.321,98']);
        $this->netflix();

        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/recurring')->assertOk()->getContent();
        foreach (['4.321,98', '199,99'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    public function test_user_text_is_escaped(): void
    {
        $this->create(['description' => '<script>alert(1)</script>']);
        $this->pay('<img src=x>', '10', '2026-10-01');

        $html = $this->actingAs($this->user)->get('/recurring')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x>', $html);
    }

    public function test_query_count_does_not_grow_with_rules(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/recurring')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->create();
        $few = $count();
        for ($i = 0; $i < 6; $i++) {
            $this->create(['description' => 'Kural '.$i]);
        }

        $this->assertSame($few, $count());
    }
}
