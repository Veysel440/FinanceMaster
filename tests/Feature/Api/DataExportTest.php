<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Models\RecurringRule;
use App\Models\Rent;
use App\Models\RentalHome;
use App\Models\RentTaxAnswer;
use App\Models\SalaryLink;
use App\Models\SavedCardPayoff;
use App\Models\Stock;
use App\Models\StockDay;
use App\Models\StockWatch;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\AccountSecurityNotification;
use App\Services\AccountService;
use App\Services\Auth\Totp;
use App\Services\Demo\DemoData;
use App\Services\Users\DataExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DataExportTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'gizli-sifre-123';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->user = User::factory()->create(['email' => 'ayse@example.test', 'password' => self::PASSWORD, 'name' => 'Ayşe Yılmaz']);
        app(DemoData::class)->populate($this->user, 7);
        $this->user->forceFill(['budget_start_day' => 15])->save();
        $goal = Goal::where('user_id', $this->user->id)->orderBy('id')->firstOrFail();
        $plan = GoalAutosave::create(['user_id' => $this->user->id, 'goal_id' => $goal->id, 'mode' => 'fixed', 'amount_minor' => 12345, 'day' => 5, 'moves_money' => false, 'next_run_on' => '2027-01-05']);
        GoalAutosaveRun::create(['goal_id' => $goal->id, 'goal_autosave_id' => $plan->id, 'period' => '2026-11', 'status' => 'saved', 'amount_minor' => 12345, 'ran_on' => '2026-11-05']);
        DB::table('budget_period_starts')->insert(['user_id' => $this->user->id, 'month' => '2026-12-01', 'starts_on' => '2026-12-11']);
        SavedCardPayoff::create(['user_id' => $this->user->id, 'monthly_minor' => 1000000, 'sort' => 'rate', 'rates' => [7 => 358], 'card_ids' => [7], 'start_month' => '2027-01-01', 'balances' => [500000, 0]]);
    }

    private function export(?User $user = null, string $password = self::PASSWORD): TestResponse
    {
        return $this->actingAs($user ?? $this->user)->postJson('/api/v1/profile/export', ['password' => $password]);
    }

    /** @return array<string, mixed> */
    private function document(TestResponse $response): array
    {
        $response->assertOk();

        return json_decode($response->streamedContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_requires_authentication_and_current_password(): void
    {
        $this->postJson('/api/v1/profile/export', ['password' => self::PASSWORD])->assertUnauthorized();
        $this->export(password: 'yanlis')->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.data_exported']);
    }

    public function test_downloads_a_json_attachment(): void
    {
        $response = $this->export()->assertOk();

        $this->assertSame('application/json; charset=utf-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=financemaster-'.now()->format('Y-m-d').'.json', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_document_has_every_section_with_correct_counts(): void
    {
        $id = $this->user->id;
        Rent::where('user_id', $id)->update(['raised_for' => '2026-12-15', 'raised_from_minor' => 18_500_00]);
        SalaryLink::create(['user_id' => $id, 'recurring_rule_id' => RecurringRule::where('user_id', $id)->where('type', 'income')->value('id'), 'previous_month' => true]);
        $home = RentalHome::create(['user_id' => $id, 'name' => 'Daire', 'share_part' => 1, 'share_whole' => 2]);
        $home->totals()->create(['year' => 2026, 'amount_minor' => 240_000_00]);
        $home->expenses()->create(['user_id' => $id, 'kind' => 'repair', 'spent_on' => '2026-06-01', 'amount_minor' => 1250_50, 'note' => 'Kombi']);
        RentTaxAnswer::create(['user_id' => $id, 'year' => 2026, 'business' => false, 'over_limit' => true, 'other_income' => false]);
        $stock = Stock::create(['code' => 'THYAO', 'live_code' => 'THYAO']);
        StockDay::create(['user_id' => $id, 'kind' => StockDay::IPO, 'name' => 'Yeni AŞ', 'on_date' => '2027-02-01']);
        StockWatch::create(['user_id' => $id, 'stock_id' => $stock->id, 'note' => 'Bilanço']);
        $doc = $this->document($this->export());

        $this->assertSame(DataExporter::FORMAT, $doc['format']);
        $this->assertSame(DataExporter::VERSION, $doc['version']);
        $this->assertSame('ayse@example.test', $doc['profile']['email']);
        $this->assertSame('Ayşe Yılmaz', $doc['profile']['name']);

        $expected = [
            'accounts' => DB::table('accounts')->where('user_id', $id)->count(),
            'categories' => DB::table('categories')->where('user_id', $id)->count(),
            'transactions' => DB::table('transactions')->where('user_id', $id)->count(),
            'transfers' => DB::table('transfers')->where('user_id', $id)->count(),
            'recurring_rules' => DB::table('recurring_rules')->where('user_id', $id)->count(),
            'installment_plans' => DB::table('installment_plans')->where('user_id', $id)->count(),
            'transaction_rules' => DB::table('transaction_rules')->where('user_id', $id)->count(),
            'import_templates' => DB::table('import_templates')->where('user_id', $id)->count(),
            'sms_patterns' => DB::table('sms_patterns')->where('user_id', $id)->count(),
            'sms_receipts' => DB::table('sms_receipts')->where('user_id', $id)->count(),
            'budgets' => DB::table('budgets')->where('user_id', $id)->count(),
            'category_expense_classes' => DB::table('category_expense_classes')->where('user_id', $id)->count(),
            'card_payoff_plans' => 1,
            'spending_plan_settings' => 1,
            'emergency_fund_settings' => 1,
            'financial_health_snapshots' => 6,
            'rents' => 1,
            'rental_homes' => 1,
            'rent_tax_answers' => 1,
            'warranties' => 2,
            'stock_watches' => 1,
            'stock_days' => 1,
            'salary_entries' => 1,
            'salary_links' => 1,
            'vehicles' => 1,
            'savings_circles' => 1,
            'term_deposits' => 1,
            'zakat_settings' => 1,
            'zakat_years' => 1,
            'zakat_payments' => 3,
            'subscription_details' => DB::table('subscription_details')->where('user_id', $id)->count(),
            'financial_insights' => DB::table('financial_insights')->where('user_id', $id)->count(),
            'planning_accounts' => DB::table('planning_accounts')->where('user_id', $id)->count(),
            'budget_rollovers' => 1,
            'budget_period_starts' => 1,
            'goals' => DB::table('goals')->where('user_id', $id)->count(),
            'scenarios' => DB::table('scenarios')->where('user_id', $id)->count(),
            'net_worth_items' => DB::table('net_worth_items')->where('user_id', $id)->count(),
            'portfolio_trades' => 4,
            'loans' => 1,
            'personal_debts' => 2,
            'projects' => 2,
            'reconciliations' => DB::table('reconciliations')->where('user_id', $id)->count(),
            'goal_autosaves' => DB::table('goal_autosaves')->where('user_id', $id)->count(),
            'goal_autosave_runs' => DB::table('goal_autosave_runs')->whereIn('goal_id', DB::table('goals')->where('user_id', $id)->select('id'))->count(),
            'goal_contributions' => DB::table('goal_contributions')->where('user_id', $id)->count(),
            'notifications' => DB::table('notifications')->where('notifiable_id', $id)->count(),
            'audit_log' => DB::table('audit_logs')->where('user_id', $id)->count(),
        ];
        foreach ($expected as $section => $count) {
            $this->assertCount($count, $doc[$section], "{$section} sayısı tutmuyor.");
        }
        $this->assertSame(['currency' => 'TRY', 'monthly' => '10000.00', 'order' => 'rate', 'rates' => [7 => '3.58'], 'account_ids' => [7], 'start_month' => '2027-01', 'balances' => ['5000.00', '0.00']], $doc['card_payoff_plans'][0]);
        $this->assertSame([['code' => 'THYAO', 'note' => 'Bilanço']], $doc['stock_watches']);
        $this->assertSame([['month' => '2027-01', 'kind' => 'salary', 'gross' => '78600.00', 'new_job' => false]], array_map(fn (array $e) => ['month' => '2027-01'] + $e, $doc['salary_entries']));
        $this->assertSame([['kind' => 'stock_ipo', 'name' => 'Yeni AŞ', 'on_date' => '2027-02-01']], $doc['stock_days']);
        $this->assertSame(['Telefon', false, 24], [$doc['warranties'][0]['name'], $doc['warranties'][0]['online'], $doc['warranties'][0]['warranty_months']]);
        $this->assertNotNull($doc['warranties'][0]['transaction_id']);
        $this->assertSame(['name' => 'Daire', 'recurring_rule_id' => null, 'category_id' => null, 'share' => '1/2', 'totals' => [['year' => 2026, 'amount' => '240000.00']], 'expenses' => [['transaction_id' => null, 'kind' => 'repair', 'date' => '2026-06-01', 'amount' => '1250.50', 'note' => 'Kombi']]], $doc['rental_homes'][0]);
        $this->assertSame(['year' => 2026, 'business' => false, 'over_limit' => true, 'other_income' => false], $doc['rent_tax_answers'][0]);
        $this->assertSame(['Araba', true, '2850.00', null], [$doc['vehicles'][0]['name'], $doc['vehicles'][0]['mtv'], $doc['vehicles'][0]['mtv_amount'], $doc['vehicles'][0]['mtv_paid_due']]);
        $this->assertSame(['12000.00', 'zakat', '9000.00', 'Komşu'], [$doc['zakat_years'][0]['amount'], $doc['zakat_payments'][0]['kind'], $doc['zakat_payments'][0]['amount'], $doc['zakat_payments'][0]['note']]);
        $this->assertSame(['Birikim Bankası', 'TRY', '150000.00', '38.00', null, null, null], array_map(fn (string $k) => $doc['term_deposits'][0][$k], ['bank', 'currency', 'principal', 'rate', 'tax_rate', 'closed_on', 'received']));
        $circle = $doc['savings_circles'][0];
        $this->assertSame(['quarter', '1.0000', 10], [$circle['asset'], $circle['quantity'], count($circle['rounds'])]);
        $this->assertSame([1, false, null, '1.0000'], [$circle['rounds'][0]['number'], $circle['rounds'][0]['mine'], $circle['rounds'][0]['person'], $circle['rounds'][0]['quantity']]);
        $this->assertSame([null, null], [$circle['rounds'][0]['transfer_id'], $circle['rounds'][0]['portfolio_trade_id']]);
        $rent = Rent::where('user_id', $id)->sole();
        $this->assertSame(['recurring_rule_id' => $rent->recurring_rule_id, 'started_on' => $rent->started_on->toDateString(), 'raised_for' => '2026-12-15', 'raised_from' => '18500.00'], $doc['rents'][0]);
        $this->assertSame(15, $doc['profile']['budget_start_day']);
        foreach (['payment_reminder_days', 'spending_alerts', 'recurring_suggestions', 'inflation_notifications'] as $preference) {
            $this->assertSame($this->user->fresh()->{$preference}, $doc['profile'][$preference]);
        }
        $this->assertSame([['fixed', '123.45', null], ['2026-11', 'saved', '123.45']], [
            [$doc['goal_autosaves'][0]['mode'], $doc['goal_autosaves'][0]['amount'], $doc['goal_autosaves'][0]['percent']],
            [$doc['goal_autosave_runs'][0]['month'], $doc['goal_autosave_runs'][0]['status'], $doc['goal_autosave_runs'][0]['amount']],
        ]);
        $this->assertSame(['month' => '2026-12', 'starts_on' => '2026-12-11'], $doc['budget_period_starts'][0]);
        $this->assertSame(['Sağlık', 'both', null, 'TRY'], array_map(fn (string $k) => $doc['budget_rollovers'][0][$k], ['category', 'mode', 'cap', 'currency']));
        $this->assertGreaterThan(50, $expected['transactions']);
        $this->assertGreaterThan(0, $expected['transfers']);
        $this->assertSame(2, $expected['scenarios']);
        $this->assertSame(['250000.00', null], array_map(fn ($s) => $s['changes'][0]['amount'], array_reverse($doc['scenarios'])));
        $this->assertSame([['780000.00', '810000.00'], 5], [array_column($doc['net_worth_items'][0]['values'], 'amount'), count($doc['net_worth_items'][1]['values'])]);
        $this->assertSame(['quarter', 'buy', '4', '8305.08', '0.00', 'TRY', 'Düğün hediyesi', null], array_values(array_intersect_key($doc['portfolio_trades'][0], array_flip(['asset', 'side', 'quantity', 'unit_price', 'fee', 'currency', 'note', 'transfer_id']))));
        $this->assertNotNull($doc['portfolio_trades'][3]['transfer_id']);
        $loan = $doc['loans'][0];
        $this->assertSame(['150000.00', '8590.00', 24, 7], [$loan['amount'], $loan['installment'], $loan['installment_count'], count($loan['payments'])]);
        $this->assertSame('150000.00', bcadd($loan['remaining'], array_reduce($loan['payments'], fn (string $sum, array $p) => bcadd($sum, $p['principal'], 2), '0'), 2));
        $this->assertSame(['Elif', 'lent', '8000.00', '5000.00', '3000.00'], [$doc['personal_debts'][0]['person'], $doc['personal_debts'][0]['direction'], $doc['personal_debts'][0]['amount'], $doc['personal_debts'][0]['remaining'], $doc['personal_debts'][0]['payments'][0]['amount']]);
        $this->assertSame(2, $expected['reconciliations']);
        $this->assertGreaterThan(0, $expected['transaction_rules']);
    }

    /** Yeni bir kullanıcı tablosu eklenince dışa aktarma unutulmasın. */
    public function test_every_user_table_is_exported_or_deliberately_left_out(): void
    {
        $technical = ['idempotency_keys', 'monthly_summary_deliveries', 'payment_reminders', 'spending_alerts', 'recurring_suggestion_notices', 'inflation_notices'];
        $sections = array_keys($this->document($this->export()));
        $tables = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())
            ->where('column_name', 'user_id')->selectRaw('table_name as t')->pluck('t')
            ->reject(fn (string $t) => str_starts_with($t, 'telescope_'))
            ->map(fn (string $t) => ['audit_logs' => 'audit_log', 'transaction_splits' => 'transactions', 'rental_home_expenses' => 'rental_homes'][$t] ?? $t)->all();

        $this->assertSame([], array_values(array_diff($tables, $sections, $technical)));
    }

    public function test_amounts_are_exact_decimal_strings_with_currency_and_names(): void
    {
        $tx = Transaction::where('user_id', $this->user->id)->orderBy('id')->firstOrFail();
        $doc = $this->document($this->export());

        $row = collect($doc['transactions'])->firstWhere('id', $tx->id);
        $this->assertSame($tx->amount->toDecimal(), $row['amount']);
        $this->assertIsString($row['amount']);
        $this->assertSame($tx->amount->currency->value, $row['currency']);
        $this->assertSame($tx->date->format('Y-m-d'), $row['date']);
        $this->assertSame(Account::find($tx->account_id)->name, $row['account']);
        // Varsayılan (ortak) kategoriler de adıyla yazılır.
        $this->assertSame(Category::find($tx->category_id)->name, $row['category']);
    }

    public function test_account_balances_are_derived_from_movements(): void
    {
        $doc = $this->document($this->export());
        $accounts = app(AccountService::class)->listFor($this->user->id, includeArchived: true);

        foreach ($accounts as $account) {
            $row = collect($doc['accounts'])->firstWhere('id', $account->id);
            $this->assertSame($account->balance->toDecimal(), $row['balance']);
        }
    }

    public function test_contains_no_secrets(): void
    {
        $totp = app(Totp::class);
        $secret = $totp->generateSecret();
        $this->user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [hash('sha256', 'kurtarmakodu')],
            'remember_token' => 'hatirla-beni-belirteci',
            'email_change_token' => hash('sha256', 'eposta-belirteci'),
        ])->save();
        $plainToken = $this->user->createToken('telefon')->plainTextToken;
        $raw = DB::table('users')->where('id', $this->user->id)->first();

        $content = $this->export()->assertOk()->streamedContent();

        foreach ([
            $raw->password, $secret, $raw->two_factor_secret, $raw->two_factor_recovery_codes,
            hash('sha256', 'kurtarmakodu'), 'hatirla-beni-belirteci', $raw->email_change_token,
            explode('|', $plainToken)[1], self::PASSWORD,
        ] as $value) {
            $this->assertStringNotContainsString((string) $value, $content);
        }
        foreach (['"password"', 'remember_token', 'two_factor_secret', 'recovery_codes', 'email_change_token', 'idempotency'] as $key) {
            $this->assertStringNotContainsString($key, $content);
        }

        $doc = json_decode($content, true);
        $this->assertTrue($doc['profile']['two_factor_enabled']);
    }

    public function test_contains_nothing_from_other_users(): void
    {
        $other = User::factory()->create(['email' => 'mehmet@example.test']);
        $account = Account::create(['user_id' => $other->id, 'name' => 'Mehmetin Gizli Hesabı', 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '10.00']);
        Transaction::create([
            'user_id' => $other->id, 'account_id' => $account->id, 'type' => 'expense',
            'category_id' => Category::whereNull('user_id')->value('id'), 'amount' => '99.99',
            'date' => now()->toDateString(), 'description' => 'Başkasının özel harcaması',
        ]);

        $content = $this->export()->assertOk()->streamedContent();

        $this->assertStringNotContainsString('mehmet@example.test', $content);
        $this->assertStringNotContainsString('Mehmetin Gizli Hesabı', $content);
        $this->assertStringNotContainsString('Başkasının özel harcaması', $content);
    }

    public function test_large_history_is_streamed_in_chunks(): void
    {
        $user = User::factory()->create();
        $account = Account::create(['user_id' => $user->id, 'name' => 'Banka', 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '0']);
        $category = Category::create(['user_id' => $user->id, 'name' => 'Market']);
        $rows = [];
        for ($i = 1; $i <= 1203; $i++) {
            $rows[] = [
                'user_id' => $user->id, 'account_id' => $account->id, 'category_id' => $category->id,
                'type' => 'expense', 'amount_minor' => $i, 'currency' => 'TRY',
                'date' => '2026-01-01', 'description' => "satır {$i}", 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 400) as $chunk) {
            DB::table('transactions')->insert($chunk);
        }

        $out = fopen('php://memory', 'w+b');
        $counts = app(DataExporter::class)->write($user, $out);
        rewind($out);
        $doc = json_decode((string) stream_get_contents($out), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(1203, $counts['transactions']);
        $this->assertCount(1203, $doc['transactions']);
        $this->assertSame('0.01', $doc['transactions'][0]['amount']);
        $this->assertSame('12.03', $doc['transactions'][1202]['amount']);
        // 1+2+…+1203 = 724206 kuruş.
        $this->assertSame('-7242.06', collect($doc['accounts'])->first()['balance'] ?? null);
    }

    public function test_empty_account_produces_valid_document(): void
    {
        $fresh = User::factory()->create(['password' => self::PASSWORD]);

        $doc = $this->document($this->export($fresh));

        $this->assertSame([], $doc['transactions']);
        $this->assertSame([], $doc['accounts']);
    }

    public function test_export_is_audited_and_user_is_notified(): void
    {
        $this->export()->assertOk()->streamedContent();

        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user->id, 'action' => 'user.data_exported']);
        Notification::assertSentTo($this->user, AccountSecurityNotification::class,
            fn (AccountSecurityNotification $n) => $n->event === AccountSecurityNotification::DATA_EXPORTED);
    }

    public function test_export_is_limited_per_hour(): void
    {
        foreach (range(1, 3) as $i) {
            $this->export()->assertOk();
        }
        $this->export()->assertTooManyRequests();

        $this->travel(61)->minutes();
        $this->export()->assertOk();
    }

    public function test_demo_account_cannot_export(): void
    {
        $demo = User::factory()->create(['password' => self::PASSWORD]);
        $demo->forceFill(['is_demo' => true])->save();

        $this->export($demo)->assertForbidden()->assertJsonPath('code', 'demo_restricted');
    }
}
