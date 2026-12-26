<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Models\Stock;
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
        config(['stocks.enabled' => true]);
        Stock::create(['code' => 'THYAO', 'live_code' => 'THYAO']);
        app(DemoData::class)->populate($this->user, 7);
        $this->user->forceFill(['budget_start_day' => 15])->save();
        $goal = Goal::where('user_id', $this->user->id)->orderBy('id')->firstOrFail();
        $plan = GoalAutosave::create(['user_id' => $this->user->id, 'goal_id' => $goal->id, 'mode' => 'fixed', 'amount_minor' => 12345, 'day' => 5, 'moves_money' => false, 'next_run_on' => '2027-01-05']);
        GoalAutosaveRun::create(['goal_id' => $goal->id, 'goal_autosave_id' => $plan->id, 'period' => '2026-11', 'status' => 'saved', 'amount_minor' => 12345, 'ran_on' => '2026-11-05']);
        DB::table('budget_period_starts')->insert(['user_id' => $this->user->id, 'month' => '2026-12-01', 'starts_on' => '2026-12-11']);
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
        $doc = $this->document($this->export());
        $id = $this->user->id;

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
            'spending_plan_settings' => 1,
            'emergency_fund_settings' => 1,
            'financial_health_snapshots' => 6,
            'subscription_details' => DB::table('subscription_details')->where('user_id', $id)->count(),
            'financial_insights' => DB::table('financial_insights')->where('user_id', $id)->count(),
            'planning_accounts' => DB::table('planning_accounts')->where('user_id', $id)->count(),
            'budget_rollovers' => 1,
            'budget_period_starts' => 1,
            'goals' => DB::table('goals')->where('user_id', $id)->count(),
            'scenarios' => DB::table('scenarios')->where('user_id', $id)->count(),
            'net_worth_items' => DB::table('net_worth_items')->where('user_id', $id)->count(),
            'portfolio_trades' => 4,
            'stock_trades' => 3,
            'stock_events' => 2,
            'stock_prices' => 2,
            'stock_levels' => 1,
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
        $this->assertSame([['THYAO', 'opening', '100', null, '7200.00', null], ['THYAO', 'buy', '50', '84', null, true], ['THYAO', 'rights_buy', '40', '1', null, true]], array_map(
            fn (array $t) => [$t['stock'], $t['side'], $t['quantity'], $t['unit_price'], $t['cost'], $t['transfer_id'] === null ? null : true], $doc['stock_trades'],
        ));
        $this->assertSame(['THYAO', '100.00000', null], [$doc['stock_events'][0]['stock'], $doc['stock_events'][0]['bonus_percent'], $doc['stock_events'][0]['reduction_percent']]);
        $this->assertSame([[null, null], ['20.00000', '1']], array_map(fn (array $e) => [$e['rights_percent'], $e['rights_price']], $doc['stock_events']));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d$/', $doc['stock_events'][1]['rights_until']);
        $this->assertSame([['THYAO', '80'], ['THYAO', '38']], array_map(fn (array $p) => [$p['stock'], $p['price']], $doc['stock_prices']));
        $this->assertSame(['THYAO', '48', '42', '39', '33.25'], array_slice(array_values($doc['stock_levels'][0]), 1));
        $dividends = array_values(array_filter($doc['transactions'], fn (array $t) => $t['stock'] !== null));
        $this->assertSame([['THYAO', 'income', '637.50', 'Dividend']], array_map(fn (array $t) => [$t['stock'], $t['type'], $t['amount'], $t['category']], $dividends));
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
            ->map(fn (string $t) => ['audit_logs' => 'audit_log', 'transaction_splits' => 'transactions'][$t] ?? $t)->all();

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
