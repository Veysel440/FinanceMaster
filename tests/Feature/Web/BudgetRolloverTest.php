<?php

namespace Tests\Feature\Web;

use App\Actions\Budget\ChangeBudgetPeriod;
use App\Actions\Budget\ChangeBudgetRollover;
use App\Domain\Budget\RolloverMode;
use App\Domain\Budget\RolloverRule;
use App\Domain\Money\Currency;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\BudgetRollover;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\BudgetLimitExceededNotification;
use App\Services\BudgetService;
use App\Services\Insights\MonthOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Devreden bütçeler (ADR 0041): sınır, uyarılar, ekran, API ve yetki. */
class BudgetRolloverTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $clothes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->travelTo('2026-12-20 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
        $this->clothes = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Giyim']);
        $this->actingAs($this->user);
    }

    private function budget(string $month, string $amount = '1000', ?Category $category = null): Budget
    {
        return Budget::create(['user_id' => $this->user->id, 'category_id' => ($category ?? $this->clothes)->id, 'amount' => $amount, 'month' => $month.'-01']);
    }

    private function tx(string $amount, string $date, ?Category $category = null): Transaction
    {
        return Transaction::create([
            'user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => ($category ?? $this->clothes)->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date,
        ]);
    }

    private function rule(Budget $budget, string $starts = '2026-10', RolloverMode $mode = RolloverMode::Both, ?int $cap = null): void
    {
        app(ChangeBudgetRollover::class)->set($budget, new RolloverRule($mode, $starts, $cap));
    }

    /** Ekim 600 arttı, kasım 1.300 harcandı: aralığa 300 geçer. */
    private function chain(RolloverMode $mode = RolloverMode::Both, ?int $cap = null): Budget
    {
        $this->budget('2026-10');
        $this->budget('2026-11');
        $december = $this->budget('2026-12');
        $this->tx('400', '2026-10-05');
        $this->tx('1300', '2026-11-30');
        $this->tx('200', '2026-12-01');
        $this->rule($december, mode: $mode, cap: $cap);

        return $december;
    }

    private function carried(Budget $budget): ?int
    {
        app(BudgetService::class)->statusFor($budget);

        return $budget->carry?->minor;
    }

    private function page(string $query = ''): TestResponse
    {
        return $this->get('/budgets'.$query)->assertOk();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function form(array $extra = []): array
    {
        return ['mode' => 'both', 'starts' => '2026-11', 'cap' => '', ...$extra];
    }

    public function test_carried_amount_reaches_every_screen(): void
    {
        $budget = $this->chain();

        $status = app(BudgetService::class)->statusFor($budget);
        $this->assertSame(['ok', '200.00', '1100.00', '15.38'], [$status['status'], $status['spent'], $status['remaining'], $status['percent']]);
        $row = app(MonthOverview::class)->for($this->user->id, 'TRY')['budgets'][0];
        $this->assertSame([130000, 20000, 15, false], [$row['limit'], $row['spent'], $row['percent'], $row['exceeded']]);
        $this->page()->assertSee('sınır ₺1.300,00', false)->assertSeeInOrder(['₺1.000,00 + ', '₺300,00', 'devir', 'Eki 2026', '₺600,00', 'Kas 2026', '₺1.300,00', '₺300,00'], false);

        $api = $this->getJson("/api/v1/budgets/{$budget->id}")->assertOk()->json('data');
        $this->assertSame(['mode' => 'both', 'carried' => '300.00', 'available' => '1300.00', 'provisional' => false], Arr::except($api['rollover'], 'steps'));
        $this->assertSame(['2026-10' => '600.00', '2026-11' => '300.00'], array_column($api['rollover']['steps'], 'next', 'month'));
        $this->assertSame(['1000.00', '1100.00'], [$api['amount'], $api['status']['remaining']]);
    }

    public function test_list_gives_the_same_result_as_single(): void
    {
        $this->chain();
        $other = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kafe']);
        $this->budget('2026-12', '50', $other);
        $list = app(BudgetService::class)->withStatuses(Budget::where('user_id', $this->user->id)->orderByDesc('month')->get());
        $this->assertCount(4, $list);
        foreach ($list as $budget) {
            $fresh = Budget::findOrFail($budget->id);
            $this->assertSame(app(BudgetService::class)->statusFor($fresh), $budget->status);
            $this->assertEquals($fresh->carry, $budget->carry);
        }
        $this->assertNull($list->firstWhere('category_id', $other->id)->carry);
    }

    public function test_surplus_mode_and_cap(): void
    {
        $budget = $this->chain(RolloverMode::Surplus, 25000);
        // Ekimden 600 değil 250 geçer; kasım 1.250 − 1.300 aşımı geçmez.
        $this->assertSame(0, $this->carried($budget));
        $this->page()->assertSee('Önceki dönemden devir yok');
        $this->rule($budget, cap: 25000);
        $this->assertSame(-5000, $this->carried($budget));
        $this->page()->assertSee('₺1.000,00 − ', false);
    }

    public function test_starting_month_itself_receives_nothing(): void
    {
        $budget = $this->chain();
        $this->rule($budget, '2026-12');
        $this->assertSame(0, $this->carried($budget));
        $this->rule($budget, '2026-11');
        $this->assertSame(-30000, $this->carried($budget));
        $this->rule($budget, '2027-01');
        $this->assertNull($this->carried($budget));
    }

    public function test_missing_budget_ends_the_rollover(): void
    {
        $budget = $this->chain();
        Budget::where('month', '2026-11-01')->delete();
        $this->assertSame(0, $this->carried($budget));
    }

    public function test_budget_in_another_currency_ends_the_rollover(): void
    {
        $budget = $this->chain();
        DB::table('budgets')->where('month', '2026-11-01')->update(['currency' => 'USD']);
        $this->assertSame(0, $this->carried($budget));
        DB::table('budgets')->where('id', $budget->id)->update(['currency' => 'USD']);
        $this->assertNull($this->carried($budget->refresh()));
    }

    public function test_correcting_the_past_corrects_the_present(): void
    {
        $budget = $this->chain();
        Transaction::where('date', '2026-10-05')->delete();
        $this->assertSame(70000, $this->carried($budget));
    }

    public function test_next_period_is_provisional(): void
    {
        $this->chain();
        $january = $this->budget('2027-01');
        $this->assertSame(110000, $this->carried($january));
        $this->assertTrue($january->carry->provisional);
        $this->page('?ay=2027-01')->assertSee('şimdilik; önceki dönem sürüyor');
        $this->page()->assertDontSee('şimdilik');
    }

    public function test_salary_period_decides_which_month_the_expense_belongs_to(): void
    {
        $budget = $this->chain();
        // Dönem ayın 15'inde başlar ve o ayın adını taşır: 5 Ekim eylüle, 1 Aralık kasıma girer.
        app(ChangeBudgetPeriod::class)->rule($this->user->id, 15, 'none');
        $this->user->refresh();
        $budget->refresh();
        $status = app(BudgetService::class)->statusFor($budget);
        $this->assertSame('2026-12-15', $budget->period['start']);
        $this->assertSame(['0.00', 100000 + 100000 - 130000 - 20000], [$status['spent'], $budget->carry->minor]);
    }

    public function test_overspending_can_use_up_the_whole_limit(): void
    {
        $this->budget('2026-11');
        $budget = $this->budget('2026-12');
        $this->tx('2500', '2026-11-10');
        $this->rule($budget, '2026-11');
        $status = app(BudgetService::class)->statusFor($budget);
        $this->assertSame(['exceeded', '-500.00', '100.00'], [$status['status'], $status['remaining'], $status['percent']]);
        $this->page()->assertSee('Önceki aşım bu dönemin sınırını tüketti.')->assertSee('₺500,00 aşıldı')->assertSee('Aşıldı');
        $row = app(MonthOverview::class)->for($this->user->id, 'TRY')['budgets'][0];
        $this->assertSame([100, true], [$row['percent'], $row['exceeded']]);
    }

    public function test_thresholds_use_the_carried_limit(): void
    {
        $budget = $this->chain();
        // 1.050 / 1.300 = %80,7; devirsiz sınıra göre %105 olurdu.
        $ids = app(BudgetService::class)->recordCrossedThresholds($this->tx('850', '2026-12-19'));
        $alert = BudgetAlert::sole();
        $this->assertSame([[$alert->id], 80, 130000, $budget->id], [$ids, $alert->threshold, $alert->limit_minor, $alert->budget_id]);
        $this->assertStringContainsString('limit 1.300,00 TRY, devir dahil', (new BudgetLimitExceededNotification($alert))->toArray($this->user)['body']);
    }

    public function test_notification_never_shows_a_negative_limit(): void
    {
        $this->budget('2026-11');
        $budget = $this->budget('2026-12');
        $this->tx('2500', '2026-11-10');
        $this->rule($budget, '2026-11');
        app(BudgetService::class)->recordCrossedThresholds($this->tx('10', '2026-12-19'));
        $body = (new BudgetLimitExceededNotification(BudgetAlert::where('threshold', 100)->sole()))->toArray($this->user)['body'];
        $this->assertStringContainsString('510,00 TRY aşıldı (harcanan 10,00 TRY / limit 0,00 TRY, devir dahil)', $body);
    }

    public function test_expense_written_to_the_past_alerts_the_present(): void
    {
        $budget = $this->chain();
        $this->tx('1100', '2026-11-15');
        app(BudgetService::class)->recordCrossedThresholdsFor($this->user->id, Currency::TRY, [[$this->clothes->id, '2026-11-15']]);
        // Aralık: 1.000 + 300 − 1.100 = 200 sınır, 200 harcandı.
        $this->assertSame([80, 100], BudgetAlert::where('budget_id', $budget->id)->orderBy('threshold')->pluck('threshold')->all());

        // Devretmeyen kategoride geçmiş gider bugünkü bütçeye dokunmaz.
        app(ChangeBudgetRollover::class)->set($budget, null);
        $this->tx('900', '2026-12-18');
        app(BudgetService::class)->recordCrossedThresholdsFor($this->user->id, Currency::TRY, [[$this->clothes->id, '2026-11-15']]);
        $this->assertSame(0, BudgetAlert::where('budget_id', $budget->id)->count());
    }

    public function test_changing_rule_or_past_budget_lets_open_budgets_alert_again(): void
    {
        $december = $this->chain();
        $october = Budget::where('month', '2026-10-01')->sole();
        $mark = function () use ($december, $october) {
            BudgetAlert::query()->delete();
            foreach ([$december, $october] as $b) {
                BudgetAlert::create(['budget_id' => $b->id, 'threshold' => 80, 'status' => 'sent', 'spent_minor' => 1, 'limit_minor' => 1, 'currency' => 'TRY']);
            }
        };
        $left = fn () => BudgetAlert::pluck('budget_id')->all();
        $november = fn () => Budget::where('month', '2026-11-01')->sole();

        $mark();
        $this->rule($december, cap: 100);
        $this->assertSame([$october->id], $left());
        $mark();
        app(BudgetService::class)->updateBudget($november(), ['amount' => '900']);
        $this->assertSame([$october->id], $left());
        $mark();
        app(BudgetService::class)->deleteBudget($november());
        $this->assertSame([$october->id], $left());
        $mark();
        $this->assertSame(1, app(BudgetService::class)->copyMonth($this->user->id, '2026-10-01', '2026-11-01'));
        $this->assertSame([$october->id], $left());

        $mark();
        app(BudgetService::class)->updateBudget($this->budget('2026-09'), ['amount' => '900']);
        $this->assertCount(2, $left(), 'Başlangıçtan önceki bütçe devri etkilemez.');
        app(ChangeBudgetRollover::class)->set($december, null);
        $mark();
        app(BudgetService::class)->updateBudget($november(), ['amount' => '800']);
        $this->assertCount(2, $left(), 'Kural yoksa geçmiş bütçe bugünü etkilemez.');
    }

    public function test_form_sets_changes_and_removes_the_rule(): void
    {
        $budget = $this->budget('2026-12');
        $url = "/budgets/{$budget->id}/devir";
        $this->page()->assertSee('düzensiz giderlerde');
        $this->page("?duzenle={$budget->id}")->assertSee('Devir: Giyim');

        $this->put($url, $this->form(['cap' => '1.250,50']))->assertRedirect('/budgets?ay=2026-12')->assertSessionHas('status', 'Devir ayarı değişti.');
        $row = BudgetRollover::sole();
        $this->assertSame([$this->user->id, $this->clothes->id, 'TRY', RolloverMode::Both, 125050, '2026-11'], [$row->user_id, $row->category_id, $row->currency, $row->mode, $row->cap_minor, $row->starts_month->format('Y-m')]);
        $this->page("?duzenle={$budget->id}")->assertSee('value="1250,50"', false)->assertSee('value="2026-11"', false);
        $this->page()->assertDontSee('düzensiz giderlerde');

        $this->put($url, $this->form(['cap' => '1250,50']))->assertSessionHas('status', __('web.settings.unchanged'));
        $this->put($url, $this->form(['mode' => 'surplus']))->assertSessionHasNoErrors();
        $this->assertSame([RolloverMode::Surplus, null], [$row->refresh()->mode, $row->cap_minor]);
        $this->put($url, ['mode' => 'none', 'starts' => 'bozuk', 'cap' => '-1'])->assertSessionHasNoErrors();
        $this->assertSame(0, BudgetRollover::count());

        $logs = AuditLog::where('action', 'budget.rollover')->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $this->assertSame(['surplus', null], [$logs->last()->before['mode'], $logs->last()->after['mode'] ?? null]);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badForms(): iterable
    {
        yield 'bilinmeyen seçim' => [['mode' => 'all'], 'mode'];
        yield 'dizi' => [['mode' => ['both']], 'mode'];
        yield 'üst sınır sıfır' => [['cap' => '0'], 'cap'];
        yield 'üst sınır eksi' => [['cap' => '-5'], 'cap'];
        yield 'dört ondalık' => [['cap' => '12,3456'], 'cap'];
        yield 'çok büyük' => [['cap' => '99999999999'], 'cap'];
        yield 'üst sınır dizi' => [['cap' => ['5']], 'cap'];
        yield 'ay yok' => [['starts' => ''], 'starts'];
        yield 'ay dizi' => [['starts' => ['2026-11']], 'starts'];
        yield 'ay bozuk' => [['starts' => '2026-13'], 'starts'];
        yield 'çok eski' => [['starts' => '2024-11'], 'starts'];
        yield 'çok ileri' => [['starts' => '2029-01'], 'starts'];
    }

    /** @param  array<string, mixed>  $extra */
    #[DataProvider('badForms')]
    public function test_bad_input_is_refused(array $extra, string $field): void
    {
        $budget = $this->budget('2026-12');
        $this->from("/budgets?duzenle={$budget->id}")->put("/budgets/{$budget->id}/devir", $this->form($extra))->assertRedirect("/budgets?duzenle={$budget->id}#devir")->assertSessionHasErrorsIn('rollover', [$field]);
        $this->assertSame(0, BudgetRollover::count());
        $this->page("?duzenle={$budget->id}");
    }

    public function test_old_starting_month_can_be_kept_but_not_moved_back(): void
    {
        $budget = $this->budget('2026-12');
        $this->rule($budget, '2023-05');
        $url = "/budgets/{$budget->id}/devir";
        $this->put($url, $this->form(['starts' => '2023-05', 'mode' => 'surplus']))->assertSessionHasNoErrors();
        $this->assertSame(RolloverMode::Surplus, BudgetRollover::sole()->mode);
        $this->put($url, $this->form(['starts' => '2023-04']))->assertSessionHasErrorsIn('rollover', ['starts']);
    }

    public function test_other_users_budget_looks_missing(): void
    {
        $budget = $this->chain();
        $this->actingAs(User::factory()->create())->put("/budgets/{$budget->id}/devir", $this->form(['mode' => 'none']))->assertNotFound();
        $this->assertSame(1, BudgetRollover::count());
        auth()->logout();
        $this->put("/budgets/{$budget->id}/devir", $this->form())->assertRedirect('/login');
    }

    public function test_request_cannot_name_another_user_or_category(): void
    {
        $budget = $this->budget('2026-12');
        $other = User::factory()->create();
        $this->put("/budgets/{$budget->id}/devir", $this->form(['user_id' => $other->id, 'category_id' => 999, 'currency' => 'USD']))->assertSessionHasNoErrors();
        $row = BudgetRollover::sole();
        $this->assertSame([$this->user->id, $this->clothes->id, 'TRY'], [$row->user_id, $row->category_id, $row->currency]);
        $this->assertSame([], $row->getFillable());
    }

    public function test_rule_on_a_shared_category_does_not_affect_another_user(): void
    {
        $shared = Category::factory()->create(['user_id' => null, 'is_default' => true, 'name' => 'Ortak']);
        $this->budget('2026-11', '1000', $shared);
        $mine = $this->budget('2026-12', '1000', $shared);
        $this->rule($mine, '2026-11');
        $other = User::factory()->create(['currency' => 'TRY']);
        Budget::create(['user_id' => $other->id, 'category_id' => $shared->id, 'amount' => '70', 'month' => '2026-11-01']);
        $theirs = Budget::create(['user_id' => $other->id, 'category_id' => $shared->id, 'amount' => '70', 'month' => '2026-12-01']);
        $this->assertNull($this->carried($theirs));
        $this->assertSame(100000, $this->carried($mine));
    }

    public function test_changes_lock_the_user_and_are_rate_limited(): void
    {
        $budget = $this->budget('2026-12');
        DB::enableQueryLog();
        $this->rule($budget);
        $first = collect(DB::getQueryLog())->pluck('query')->first(fn (string $q) => str_contains($q, 'users') || str_contains($q, 'budget_rollovers'));
        $this->assertStringContainsString('for update', $first);
        foreach (range(1, 20) as $i) {
            $this->put("/budgets/{$budget->id}/devir", ['mode' => 'x']);
        }
        $this->put("/budgets/{$budget->id}/devir", $this->form())->assertStatus(429);
    }

    public function test_query_count_does_not_grow(): void
    {
        $this->chain();
        $count = function (): int {
            $budgets = Budget::where('user_id', $this->user->id)->where('month', '2026-12-01')->get();
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(BudgetService::class)->withStatuses($budgets);

            return count(DB::getQueryLog());
        };
        $one = $count();
        foreach (range(1, 6) as $i) {
            $category = Category::factory()->create(['user_id' => $this->user->id]);
            foreach (['2026-08', '2026-09', '2026-10', '2026-11', '2026-12'] as $month) {
                $last = $this->budget($month, '100', $category);
            }
            $this->rule($last, '2026-08');
        }
        $this->assertSame($one, $count());
        BudgetRollover::query()->delete();
        // Devir kullanmayana yalnızca kural sorgusu eklenir: zincir, harcama ve payları okunmaz.
        $this->assertSame($one - 3, $count());
    }

    public function test_privacy_mode_hides_the_trail(): void
    {
        $this->chain();
        $html = $this->withCookie('privacy', 'on')->get('/budgets')->assertOk()->assertSee('devir')->getContent();
        foreach (['1.000,00', '1.300,00', '600,00', '300,00'] as $amount) {
            $this->assertStringNotContainsString($amount, $html);
        }
    }

    public function test_english_page(): void
    {
        $budget = $this->chain();
        $this->user->update(['locale' => 'en']);
        $this->page("?duzenle={$budget->id}")->assertSee('Rollover: Giyim')->assertSee('Where does it come from?')->assertDontSee('budgets.rollover');
    }

    public function test_rule_goes_with_the_category(): void
    {
        $this->chain();
        Transaction::query()->delete();
        Budget::query()->delete();
        $this->clothes->delete();
        $this->assertSame(0, BudgetRollover::count());
    }
}
