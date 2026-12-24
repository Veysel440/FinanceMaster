<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetService;
use App\Services\Insights\BudgetPace;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Bütçeler: ay gezinmesi, hız tahmini, kopyalama, form ve yetki. */
class BudgetPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $market;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id]);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    private function budget(string $amount = '1000', string $month = '2026-12-01', ?Category $category = null): Budget
    {
        return Budget::create(['user_id' => $this->user->id, 'category_id' => ($category ?? $this->market)->id, 'amount' => $amount, 'month' => $month]);
    }

    private function spend(string $amount, string $date = '2026-12-05', ?Category $category = null): void
    {
        Transaction::create([
            'user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => ($category ?? $this->market)->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date,
        ]);
    }

    // --- Hız hesabı ---

    public function test_pace_projects_linearly_in_minor_units(): void
    {
        $today = CarbonImmutable::parse('2026-12-10');
        // 10 günde 400 TL → 31 günde 1240 TL; sınır 1000 → "hızlı gidiyor".
        $p = BudgetPace::of(40000, 100000, $today->startOfMonth(), $today);

        $this->assertSame('current', $p['phase']);
        $this->assertSame(124000, $p['projected']);
        $this->assertSame('pace', $p['state']);
        $this->assertSame(32, $p['progress']);
        // Kalan 600 TL, bugün dahil 22 gün: 2727,27 → aşağı yuvarlanır.
        $this->assertSame(2727, $p['dailyLeft']);
    }

    public function test_pace_states_and_phases(): void
    {
        $today = CarbonImmutable::parse('2026-12-31');
        $this->assertSame('exceeded', BudgetPace::of(100001, 100000, $today, $today)['state']);
        $this->assertSame('near', BudgetPace::of(80000, 100000, $today, $today)['state']);
        $this->assertSame('ok', BudgetPace::of(79999, 100000, $today, $today)['state']);
        $this->assertSame(0, BudgetPace::of(100000, 100000, $today, $today)['dailyLeft']);

        $past = BudgetPace::of(99999, 100000, CarbonImmutable::parse('2026-11-01'), $today);
        $this->assertSame(['past', null, null], [$past['phase'], $past['projected'], $past['progress']]);
        $this->assertSame('near', $past['state'], 'Geçmiş ay için hız tahmini yapılmaz');
        $this->assertSame('future', BudgetPace::of(0, 1, CarbonImmutable::parse('2027-01-01'), $today)['phase']);
    }

    // --- Sayfa ---

    /** Sınıra tam eşit olmak aşmak değildir; sıfır sınır bölme hatası vermez. */
    public function test_pace_boundaries(): void
    {
        $last = CarbonImmutable::parse('2026-12-31');
        $equal = BudgetPace::of(100000, 100000, $last, $last);
        $this->assertSame(['near', 100, 0], [$equal['state'], $equal['percent'], $equal['remaining']]);

        // 10 günde 200 TL → 31 günde tam 620 TL: sınır 620 ise hız uygundur, 619,99 ise değildir.
        $tenth = CarbonImmutable::parse('2026-12-10');
        $this->assertSame('ok', BudgetPace::of(20000, 62000, $tenth, $tenth)['state']);
        $this->assertSame('pace', BudgetPace::of(20000, 61999, $tenth, $tenth)['state']);

        $this->assertSame([0, 'ok'], [BudgetPace::of(0, 0, $tenth, $tenth)['percent'], BudgetPace::of(0, 0, $tenth, $tenth)['state']]);
        $this->assertSame('exceeded', BudgetPace::of(1, 0, $tenth, $tenth)['state']);
    }

    public function test_month_page_lists_only_that_month_with_spending(): void
    {
        $this->budget('1000');
        $rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
        $this->budget('5', '2026-11-01', $rent);
        $this->spend('1200');
        $this->spend('999', '2026-11-20'); // geçen ay

        $this->actingAs($this->user)->get('/budgets')->assertOk()
            ->assertSee('Aralık 2026')
            ->assertSee('break-words text-ink">Market</span>', false)->assertDontSee('break-words text-ink">Kira</span>', false)
            ->assertSee(__('budgets.list.exceededTag'))
            ->assertSee('₺1.200,00')
            ->assertSee(__('budgets.list.exceededBy', ['amount' => '₺200,00']));

        $this->actingAs($this->user)->get('/budgets?ay=2026-11')->assertOk()
            ->assertSee('Kasım 2026')->assertSee(__('web.budgets.final'));
    }

    public function test_bad_month_in_address_falls_back_to_this_month(): void
    {
        foreach (['2026-13', 'x', '1999-12', '2026-1', '2026-12-01'] as $bad) {
            $this->actingAs($this->user)->get('/budgets?ay='.$bad)->assertOk()->assertSee('Aralık 2026');
        }
    }

    public function test_budget_is_created_with_local_amount(): void
    {
        $this->actingAs($this->user)->post('/budgets', ['category_id' => $this->market->id, 'amount' => '2.500,50', 'month' => '2027-01'])
            ->assertRedirect(route('budgets.index', ['ay' => '2027-01']))->assertSessionHas('status');

        $b = Budget::firstOrFail();
        $this->assertSame(250050, $b->amount->minor);
        $this->assertSame('TRY', $b->currency);
        $this->assertSame('2027-01-01', $b->month->toDateString());
    }

    public function test_second_budget_for_the_same_month_is_refused(): void
    {
        $this->budget();

        $this->actingAs($this->user)->from('/budgets')->post('/budgets', ['category_id' => $this->market->id, 'amount' => '10', 'month' => '2026-12'])
            ->assertSessionHasErrors('month');
        $this->assertSame(1, Budget::count());
    }

    public function test_unique_race_is_a_form_error_not_a_500(): void
    {
        $this->mock(BudgetService::class)->shouldReceive('createBudget')
            ->andThrow(new UniqueConstraintViolationException('mysql', 'insert', [], new \Exception('dup')));

        $this->actingAs($this->user)->from('/budgets')->post('/budgets', ['category_id' => $this->market->id, 'amount' => '10', 'month' => '2026-12'])
            ->assertRedirect('/budgets')->assertSessionHasErrors(['month' => __('web.budgets.duplicate')]);
    }

    public function test_foreign_or_unknown_category_is_refused(): void
    {
        $foreign = Category::factory()->create();

        $this->actingAs($this->user)->from('/budgets')->post('/budgets', ['category_id' => $foreign->id, 'amount' => '10', 'month' => '2026-12'])
            ->assertSessionHasErrors('category_id');
        $this->assertSame(0, Budget::count());
    }

    public function test_edit_prefills_and_saves(): void
    {
        $b = $this->budget('1250');

        $this->actingAs($this->user)->get('/budgets?duzenle='.$b->id)->assertOk()
            ->assertSee('value="1250,00"', false)->assertSee('aria-current="true"', false);

        $this->actingAs($this->user)->put('/budgets/'.$b->id, ['category_id' => $this->market->id, 'amount' => '900', 'month' => '2026-12'])
            ->assertRedirect(route('budgets.index', ['ay' => '2026-12']));
        $this->assertSame(90000, $b->fresh()->amount->minor);
    }

    public function test_someone_elses_budget_looks_missing(): void
    {
        $owner = User::factory()->create();
        $theirs = Budget::create(['user_id' => $owner->id, 'category_id' => Category::factory()->create(['user_id' => $owner->id])->id, 'amount' => '77', 'month' => '2026-12-01']);

        $this->actingAs($this->user)->put('/budgets/'.$theirs->id, ['category_id' => $this->market->id, 'amount' => '1', 'month' => '2026-12'])->assertNotFound();
        $this->actingAs($this->user)->delete('/budgets/'.$theirs->id)->assertNotFound();
        $this->actingAs($this->user)->get('/budgets?duzenle='.$theirs->id)->assertOk()->assertDontSee('value="77,00"', false);
        $this->assertSame(7700, $theirs->fresh()->amount->minor);
    }

    public function test_delete_returns_to_the_budgets_month(): void
    {
        $b = $this->budget('10', '2026-11-01');

        $this->actingAs($this->user)->delete('/budgets/'.$b->id)->assertRedirect(route('budgets.index', ['ay' => '2026-11']));
        $this->assertModelMissing($b);
    }

    // --- Kopyalama ---

    public function test_copy_brings_last_months_budgets_once(): void
    {
        $rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
        $this->budget('1000', '2026-11-01');
        $this->budget('7500', '2026-11-01', $rent);
        $this->budget('1200', '2026-12-01'); // Market bu ay zaten var: dokunulmaz

        $this->actingAs($this->user)->get('/budgets')->assertSee(__('web.budgets.copy', ['count' => 1]));
        $this->actingAs($this->user)->post('/budgets/kopyala', ['ay' => '2026-12'])
            ->assertRedirect(route('budgets.index', ['ay' => '2026-12']))
            ->assertSessionHas('status', trans_choice('web.budgets.copied', 1, ['count' => 1]));

        $december = Budget::whereDate('month', '2026-12-01')->get()->keyBy('category_id');
        $this->assertSame(120000, $december[$this->market->id]->amount->minor);
        $this->assertSame(750000, $december[$rent->id]->amount->minor);

        // İkinci çağrı hiçbir şey yapmaz.
        $this->actingAs($this->user)->post('/budgets/kopyala', ['ay' => '2026-12'])
            ->assertSessionHas('status', trans_choice('web.budgets.copied', 0, ['count' => 0]));
        $this->assertSame(4, Budget::count());
        // Yalnızca kopyalanan bütçe denetim kaydına yazılır (testteki doğrudan oluşturulanlar yazılmaz).
        $this->assertSame(1, AuditLog::where('action', 'budget.created')->count());
    }

    public function test_copy_never_touches_other_users(): void
    {
        $owner = User::factory()->create();
        Budget::create(['user_id' => $owner->id, 'category_id' => Category::factory()->create(['user_id' => $owner->id])->id, 'amount' => '5', 'month' => '2026-11-01']);

        $this->actingAs($this->user)->post('/budgets/kopyala', ['ay' => '2026-12']);

        $this->assertSame(0, Budget::where('user_id', $this->user->id)->count());
        $this->assertSame(1, Budget::count());
    }

    public function test_copy_with_bad_month_is_refused(): void
    {
        $this->actingAs($this->user)->from('/budgets')->post('/budgets/kopyala', ['ay' => '2026-12-01'])->assertSessionHasErrors('form');
    }

    public function test_query_count_does_not_grow_with_budgets(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/budgets')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->budget();
        $this->spend('5');
        $few = $count();
        for ($i = 0; $i < 8; $i++) {
            $c = Category::factory()->create(['user_id' => $this->user->id]);
            $this->budget('100', '2026-12-01', $c);
            $this->spend('3', '2026-12-02', $c);
        }

        $this->assertSame($few, $count());
    }

    public function test_privacy_mode_hides_amounts(): void
    {
        $this->budget('4321.98');
        $this->spend('1234.56');

        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/budgets')->assertOk()->getContent();
        foreach (['4.321,98', '1.234,56', '3.087,42'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    /** İleri tarihli harcama hıza girmez; tahmine bir kez eklenir. */
    public function test_pace_does_not_multiply_spending_dated_later(): void
    {
        $today = CarbonImmutable::parse('2026-12-10');
        // 10 günde 100 TL + ayın 25'ine yazılmış 500 TL: 31 günde 310 + 500.
        $p = BudgetPace::of(60000, 100000, $today->startOfMonth(), $today, upcoming: 50000);
        $this->assertSame([81000, 'ok', 50000, 40000], [$p['projected'], $p['state'], $p['upcoming'], $p['remaining']]);

        $this->budget('1000');
        $this->spend('100');
        $this->spend('500', '2026-12-25');
        $this->actingAs($this->user)->get('/budgets')->assertOk()
            ->assertSee('₺600,00')->assertSee('₺810,00')->assertDontSee('₺1.860,00')
            ->assertSee(__('budgets.list.upcoming', ['amount' => '₺500,00']));
        $this->get('/budgets?ay=2026-11')->assertOk()->assertDontSee('₺500,00');
    }

    public function test_rollover_rule_left_without_a_budget_can_be_removed(): void
    {
        $budget = $this->budget();
        $this->actingAs($this->user)->put("/budgets/{$budget->id}/devir", ['mode' => 'both', 'starts' => '2026-11', 'cap' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('budget_rollovers', 1);
        $url = route('budgets.rollover.destroy', $this->market->id);
        $this->get('/budgets')->assertDontSee($url, false);

        $budget->delete();
        $this->get('/budgets')->assertOk()->assertSee(__('budgets.rollover.idleTitle'))->assertSee('action="'.$url.'"', false);

        $this->actingAs(User::factory()->create())->delete($url)->assertNotFound();
        $this->assertDatabaseCount('budget_rollovers', 1);
        $this->actingAs($this->user)->from('/budgets')->delete($url)->assertRedirect('/budgets')->assertSessionHas('status', __('budgets.rollover.removed'));
        $this->assertDatabaseCount('budget_rollovers', 0);
        $this->assertSame('budget.rollover', AuditLog::where('user_id', $this->user->id)->latest('id')->value('action'));
        $this->delete($url)->assertNotFound();
    }
}
