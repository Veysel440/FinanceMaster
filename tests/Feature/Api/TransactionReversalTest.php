<?php

namespace Tests\Feature\Api;

use App\Actions\Transactions\ReversalReason;
use App\Actions\Transactions\ReverseTransaction;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Exceptions\ReversalConflict;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Project;
use App\Models\Reconciliation;
use App\Models\Transaction;
use App\Models\TransactionSplit;
use App\Models\User;
use App\Services\AccountService;
use App\Services\BudgetService;
use App\Services\Import\ImportPreview;
use App\Services\Inflation\InflationCalculator;
use App\Services\Insights\BudgetPace;
use App\Services\Insights\MonthOverview;
use App\Services\Insights\PeriodReport;
use App\Services\Insights\SpendingAnomalies;
use App\Services\Insights\SpendingProfile;
use App\Services\Insights\YearReview;
use App\Services\Planning\EmergencyFund;
use App\Services\Planning\RecurringDetector;
use App\Services\Projects\ProjectBudgets;
use App\Services\Reconciliation\Reconciliations;
use App\Services\Users\AccountEraser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Ters kayıt (ADR 0071): asıl harcama değişmez, iptal eksi tutarlı gider olarak
 * yazılır; eksi gideri okuyan her toplam, oran ve gösterim doğru kalır.
 */
class TransactionReversalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $market;

    private Category $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-20 10:00:00');
        CarbonImmutable::setTestNow('2026-12-20 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'opening_balance' => '1000']);
        [$this->market, $this->home] = array_map(fn (string $name) => Category::factory()->create(['user_id' => $this->user->id, 'name' => $name]), ['Market', 'Ev']);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        // Her testin sonunda muhasebe kuralları sağlanır.
        $this->assertSame(0, Artisan::call('finance:ledger:check'), Artisan::output());
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $data */
    private function spend(string $amount, string $date = '2026-12-10', array $data = []): Transaction
    {
        return Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->market->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date, 'description' => 'Migros', ...$data])->refresh();
    }

    private function reverse(Transaction $original, ?string $amount = null, string $on = '2026-12-15'): Transaction
    {
        return app(ReverseTransaction::class)->handle($original, $amount === null ? $original->amount : Money::of($amount, Currency::TRY), CarbonImmutable::parse($on), ReversalReason::BankCancellation);
    }

    /** @param  array<string, mixed>  $change */
    private function change(Transaction $t, array $change): TestResponse
    {
        return $this->putJson("/api/v1/transactions/{$t->id}", ['account_id' => $t->account_id, 'category_id' => $t->category_id, 'type' => $t->type,
            'amount' => $t->amount->toDecimal(), 'date' => $t->date->toDateString(), 'description' => $t->description, ...$change]);
    }

    /** @return array<int, int> */
    private function shares(Transaction $transaction): array
    {
        return TransactionSplit::where('transaction_id', $transaction->id)->pluck('amount_minor', 'category_id')->all();
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-20');
    }

    public function test_a_reversal_copies_the_purchase_and_is_audited(): void
    {
        $project = Project::create(['user_id' => $this->user->id, 'name' => 'Tadilat', 'kind' => Project::ONGOING]);
        $original = $this->spend('250', data: ['project_id' => $project->id]);
        $before = $original->getAttributes();

        $reversal = $this->reverse($original);

        $this->assertSame($before, $original->refresh()->getAttributes());
        $this->assertSame([-25000, '2026-12-15', $this->bank->id, $this->market->id, $project->id, 'Migros', $original->id],
            [$reversal->amount->minor, $reversal->date->toDateString(), $reversal->account_id, $reversal->category_id, $reversal->project_id, $reversal->description, $reversal->reverses_transaction_id]);
        $log = AuditLog::where('action', 'transaction.reversed')->sole();
        $this->assertSame([$original->id, 'bank_cancellation', $reversal->id], [$log->subject_id, $log->after['reason'], $log->after['reversal_id']]);

        $this->getJson("/api/v1/transactions/{$reversal->id}")->assertOk()
            ->assertJsonPath('data.is_reversal', true)->assertJsonPath('data.reverses_transaction_id', $original->id)->assertJsonPath('data.amount', '-250.00');
        $this->getJson("/api/v1/transactions/{$original->id}")
            ->assertJsonPath('data.is_reversal', false)->assertJsonPath('data.reverses_transaction_id', null)->assertJsonPath('data.amount', '250.00');
    }

    public function test_reversals_never_exceed_the_purchase(): void
    {
        $original = $this->spend('100');
        $this->reverse($original, '60');

        foreach (['40.01', '0', '-1'] as $amount) {
            try {
                $this->reverse($original, $amount);
                $this->fail("Yazılmamalıydı: {$amount}");
            } catch (ReversalConflict $e) {
                $this->assertSame('reversal_exceeds_amount', $e->errorCode);
            }
        }
        $this->reverse($original, '40');
        $this->assertSame(0, (int) Transaction::sum('amount_minor'));
    }

    public function test_only_a_plain_purchase_can_be_reversed(): void
    {
        $plain = $this->spend('100');
        foreach ([
            'reversal_before_original' => fn () => $this->reverse($plain, on: '2026-12-09'),
            'not_reversible' => fn () => $this->reverse($this->spend('100', data: ['type' => 'income'])),
        ] as $code => $try) {
            try {
                $try();
                $this->fail($code);
            } catch (DomainConflict $e) {
                $this->assertSame($code, $e->errorCode);
            }
        }
        $reversal = $this->reverse($plain);
        $this->expectExceptionObject(ReversalConflict::notReversible());
        $this->reverse($reversal);
    }

    public function test_split_shares_close_to_the_penny_over_partial_reversals(): void
    {
        $id = $this->postJson('/api/v1/transactions', ['account_id' => $this->bank->id, 'category_id' => $this->market->id, 'type' => 'expense', 'amount' => '100.00', 'date' => '2026-12-10',
            'splits' => [['category_id' => $this->home->id, 'amount' => '33.33']]])->assertCreated()->json('data.id');
        $original = Transaction::findOrFail($id);

        foreach (['0.01', '49.99', '33.34', '16.66'] as $amount) {
            $reversal = $this->reverse($original, $amount);
            $share = $this->shares($reversal)[$this->home->id] ?? 0;
            $this->assertTrue($share <= 0 && $share >= $reversal->amount->minor);
        }

        $this->assertSame([0, 0], [(int) Transaction::sum('amount_minor'), (int) TransactionSplit::sum('amount_minor')]);
        $report = PeriodReport::build($this->user->id, 'TRY', PeriodReport::window('month', $this->today()));
        $this->assertSame([0, []], [$report['totals']['expense'], $report['categories']]);

        // Asıl işlemin bölmesi değişince iptallerin payları da yeniden kapanır.
        $this->change($original, ['splits' => [['category_id' => $this->home->id, 'amount' => '70.01']]])->assertOk();
        $this->assertSame(0, (int) TransactionSplit::sum('amount_minor'));
    }

    public function test_balance_budget_project_and_reconciliation_after_a_reversal(): void
    {
        $budget = Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $this->market->id, 'amount' => '500', 'month' => '2026-12-01']);
        $project = Project::create(['user_id' => $this->user->id, 'name' => 'Tadilat', 'kind' => Project::ONGOING, 'budget_minor' => 50000, 'budget_currency' => 'TRY']);
        $original = $this->spend('250', data: ['project_id' => $project->id]);
        $service = app(Reconciliations::class);
        $service->start($this->bank, '2026-12-12', 75000);
        $done = Reconciliation::sole();

        $this->reverse($original);

        // Kapanmış mutabakat bozulmaz; silmede olduğu gibi geriye dönük fark çıkmaz.
        $this->assertSame([0, 75000, 100000], [$service->drift($this->bank, $done), $service->bookBalance($this->bank, '2026-12-12'), app(AccountService::class)->balanceOf($this->bank)->minor]);
        $status = app(BudgetService::class)->statusFor($budget->refresh());
        $this->assertSame('0.00', $status['percent'] ?? $status['percentage'] ?? null, json_encode($status));
        $state = app(ProjectBudgets::class)->of($this->user->id, Project::all(), $this->today())[$project->id];
        $this->assertSame(0, $state['spent'] ?? $state['spent_minor'] ?? null, json_encode($state));
    }

    public function test_a_reversed_purchase_is_locked_but_its_category_carries_over(): void
    {
        $original = $this->spend('100');
        $reversal = $this->reverse($original, '40');

        foreach ([['amount' => '90'], ['date' => '2026-12-11'], ['type' => 'income']] as $change) {
            $this->change($original, $change)->assertConflict()->assertJsonPath('code', 'transaction_reversed');
        }
        $this->deleteJson("/api/v1/transactions/{$original->id}")->assertConflict()->assertJsonPath('code', 'transaction_reversed');
        $this->change($reversal, ['amount' => '10', 'description' => 'Başka'])->assertConflict()->assertJsonPath('code', 'reversal_managed');

        $this->change($original, ['category_id' => $this->home->id, 'description' => 'Bim'])->assertOk();
        $this->assertSame([$this->home->id, 'Bim', -4000], [$reversal->refresh()->category_id, $reversal->description, $reversal->amount->minor]);

        // İptal kaydı silinince işlem yeniden serbesttir; silme nedeni denetim kaydındadır.
        $this->deleteJson("/api/v1/transactions/{$reversal->id}")->assertOk();
        $this->deleteJson("/api/v1/transactions/{$original->id}")->assertOk();
        $this->assertSame(['manual', 'manual'], AuditLog::where('action', 'transaction.deleted')->get()->map(fn (AuditLog $l) => $l->before['deletion_reason'])->all());
    }

    public function test_rules_and_projects_move_the_reversal_with_the_purchase(): void
    {
        $original = $this->spend('100');
        $reversal = $this->reverse($original);
        $rule = $this->postJson('/api/v1/transaction-rules', ['name' => 'Migros', 'match_type' => 'contains', 'pattern' => 'migros', 'category_id' => $this->home->id])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/transaction-rules/{$rule}/apply")->assertOk();
        $this->assertSame($this->home->id, $reversal->refresh()->category_id);

        $project = Project::create(['user_id' => $this->user->id, 'name' => 'Tadilat', 'kind' => Project::ONGOING]);
        $this->postJson("/api/v1/projects/{$project->id}/transactions", ['transaction_ids' => [$original->id]])->assertOk();
        $this->assertSame($project->id, $reversal->refresh()->project_id);
    }

    public function test_the_page_shows_a_refund_without_a_double_minus(): void
    {
        $original = $this->spend('250');
        $reversal = $this->reverse($original);
        app()->setLocale('tr');
        $this->assertStringContainsString('+₺250,00', str_replace("\u{00A0}", '', strip_tags(Blade::render('<x-ui.amount :minor="-25000" currency="TRY" kind="expense" />'))));

        foreach (['transactions.index', 'calendar.index', 'dashboard', 'reports.index', 'year-review.index', 'spending-plan.index', 'projects.index'] as $page) {
            $this->assertDoesNotMatchRegularExpression('/[−-]\s*(<[^>]+>\s*)*[−-]₺/u', $this->get(route($page))->assertOk()->getContent(), $page);
        }
        $this->get('/transactions')->assertOk()->assertSee('iptal kaydı')->assertSee('iptal edildi')
            ->assertDontSee(route('transactions.edit', $reversal->id))->assertSee(route('transactions.edit', $original->id));
        $this->get(route('transactions.edit', $reversal->id))->assertRedirect(route('transactions.index'))->assertSessionHasErrors('form');
        $this->get(route('transactions.edit', $original->id))->assertOk()->assertSee('Bu harcama iptal edildi');
        $this->from('/transactions')->delete(route('transactions.destroy', $original->id))->assertRedirect('/transactions')->assertSessionHasErrors('form');
        $this->assertSame(2, Transaction::count());
    }

    public function test_exports_name_the_reversal(): void
    {
        $this->reverse($this->spend('250'));

        $csv = $this->get('/api/v1/transactions/export?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('İptal', $csv);
        $this->assertDoesNotMatchRegularExpression('/--|−-/u', $csv);
    }

    public function test_a_bank_statement_refund_line_is_not_imported_again(): void
    {
        $this->reverse($this->spend('250'));
        $row = fn (string $type) => ['line' => 2, 'date' => '2026-12-15', 'description' => 'IPTAL', 'type' => $type, 'amount' => '250.00', 'error' => null];

        $this->assertSame([true, false], array_column(app(ImportPreview::class)->annotate($this->bank, [$row('income'), $row('expense')]), 'duplicate'));
    }

    public function test_reversed_purchases_leave_alerts_series_and_year_highlights(): void
    {
        app(SpendingAnomalies::class)->scan();
        foreach (range(1, 12) as $i) {
            $this->spend((string) (100 + $i), $this->today()->subDays($i * 9)->toDateString(), ['created_at' => now()]);
        }
        $this->reverse($this->spend('5000', '2026-12-19', ['created_at' => now()]), on: '2026-12-20');
        $this->travel(10)->minutes();
        app(SpendingAnomalies::class)->scan();
        $this->assertSame(0, DB::table('spending_alerts')->count());
        // Aynı harcama iptal edilmeseydi uyarı olurdu.
        $control = $this->spend('5000', '2026-12-19', ['created_at' => now()]);
        $this->travel(10)->minutes();
        app(SpendingAnomalies::class)->scan();
        $this->assertSame([$control->id], DB::table('spending_alerts')->pluck('transaction_id')->all());
        $control->delete();
        $this->assertSame(11200, YearReview::build($this->user->id, 'TRY', 2026, $this->today())['biggest'][0]['minor']);

        // Her ay gelip iptal edilen harcama düzenli ödeme sayılmaz; iptal edilmeyen sayılır.
        foreach (['Spor' => true, 'Dergi' => false] as $name => $reversed) {
            foreach (['2026-08-05', '2026-09-05', '2026-10-05', '2026-11-05', '2026-12-05'] as $day) {
                $t = $this->spend('300', $day, ['description' => $name.' Uyelik', 'category_id' => $this->home->id]);
                $reversed ? $this->reverse($t, on: $day) : null;
            }
        }
        $names = json_encode(app(RecurringDetector::class)->detect($this->user->id, $this->today()), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Dergi', $names);
        $this->assertStringNotContainsString('Spor', $names);
    }

    public function test_a_month_with_more_refunds_than_spending_keeps_every_ratio_in_bounds(): void
    {
        $this->market->update(['expense_class' => 'mandatory_fixed']);
        $budget = Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $this->market->id, 'amount' => '500', 'month' => '2026-12-01']);
        $this->spend('1000', '2026-12-01', ['type' => 'income']);
        $this->reverse($this->spend('900', '2026-11-20'), on: '2026-12-05');
        $this->spend('100', '2026-12-06', ['category_id' => $this->home->id]);

        $status = app(BudgetService::class)->statusFor($budget->refresh());
        $this->assertSame('0.00', $status['percent'] ?? $status['percentage'] ?? null, json_encode($status));
        $this->assertSame(0, BudgetPace::percent(-90000, 50000));

        $month = app(MonthOverview::class)->for($this->user->id, 'TRY');
        $this->assertSame([['Ev', 100]], array_map(fn (array $c) => [$c['name'], $c['share']], $month['categories']));

        $report = PeriodReport::build($this->user->id, 'TRY', PeriodReport::window('month', $this->today()));
        $this->assertSame([-80000, 100], [$report['totals']['expense'], $report['totals']['savingRate']]);
        $this->assertSame([100], array_column($report['categories'], 'share'));
        $this->assertNull(PeriodReport::change(100, -5));

        $first = $this->today()->startOfMonth();
        $this->assertSame(-80000, app(SpendingProfile::class)->months($this->user->id, 'TRY', $first, $this->today())['2026-12']['expense']);
        $this->get('/')->assertOk()->assertDontSee('height: -')->assertDontSee('width: -');
        $this->get('/reports')->assertOk()->assertDontSee('height: -')->assertDontSee('width: -');
    }

    public function test_emergency_fund_and_inflation_survive_a_negative_month(): void
    {
        foreach (['2026-08', '2026-09', '2026-10'] as $m) {
            $this->spend('300', $m.'-05', ['expense_class' => 'mandatory_fixed']);
        }
        $this->reverse($this->spend('900', '2026-10-06', ['expense_class' => 'mandatory_fixed']), on: '2026-11-02');
        $fund = app(EmergencyFund::class)->for($this->user->id, 'TRY', $this->today());
        $history = $fund['expense']['history'] ?? $fund['history'] ?? null;
        $this->assertIsArray($history, json_encode(array_keys($fund)));
        $this->assertGreaterThanOrEqual(0, min($history));
        $this->assertGreaterThanOrEqual(0, $fund['need_minor'] ?? 0);

        // İadesi giderini geçen kategori eksi ağırlık almaz.
        $profile = json_encode(app(InflationCalculator::class)->profile($this->user->id, 'TRY', $this->today()));
        $this->assertDoesNotMatchRegularExpression('/"(weight|share)":"?-/', $profile);
    }

    public function test_account_erasure_removes_reversals_first(): void
    {
        $this->reverse($this->spend('250'));
        $user = $this->user;
        app(AccountEraser::class)->purgeData($user);
        $this->assertSame(0, Transaction::count());
    }
}
