<?php

namespace Tests\Feature\Api;

use App\Actions\Transactions\UpdateTransaction;
use App\Jobs\DeliverBudgetAlerts;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Finansal bütünlük denetiminin bulguları (Paket 1). Her test bir bulgunun
 * yeniden ortaya çıkmasını engeller: yarış, yönetilen kayıtların elle
 * bozulması, saat dilimi, gelecek tarihli hareketler, sınırlar.
 */
class FinancialIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-20 09:00:00');
        CarbonImmutable::setTestNow('2026-03-20 09:00:00');

        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'opening_balance' => '1000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** Türkiye saatiyle 20 Mart 01:30; UTC'de hâlâ 19 Mart. */
    private function afterMidnightInIstanbul(): void
    {
        $this->travelTo('2026-03-19 22:30:00');
        CarbonImmutable::setTestNow('2026-03-19 22:30:00');
    }

    private function card(): Account
    {
        return Account::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Kart', 'type' => 'credit_card',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000',
        ]);
    }

    private function installmentTransaction(): Transaction
    {
        $card = $this->card();
        $this->actingAs($this->user)->postJson('/api/v1/installment-plans', [
            'account_id' => $card->id, 'category_id' => $this->category->id,
            'amount' => '900.00', 'installment_count' => 3, 'purchase_date' => '2026-03-20',
        ])->assertCreated();

        return Transaction::whereNotNull('installment_plan_id')->sole();
    }

    // --- F1: bütçe eşiği yarışı ---

    public function test_mysql_connections_read_committed_rows_after_a_lock(): void
    {
        // REPEATABLE READ'de kilidi bekleyen ikinci gider, ilk okumasının
        // anlık görüntüsünü kullanır ve diğerinin commit ettiği gideri görmez:
        // eşik ya hiç bildirilmez ya da iki kez kaydedilmeye çalışılır.
        // MariaDB 11.1'den eski sürümler değişkeni yalnızca tx_isolation adıyla bilir.
        $variable = str_contains((string) DB::scalar('SELECT VERSION()'), 'MariaDB') ? 'tx_isolation' : 'transaction_isolation';
        $level = DB::selectOne("SELECT @@{$variable} AS level")->level;

        $this->assertSame('READ-COMMITTED', $level);
        // Sunucu MariaDB ise hangi bağlantı adı seçilirse seçilsin.
        $this->assertSame('READ COMMITTED', config('database.connections.mysql.isolation_level'));
        $this->assertSame('READ COMMITTED', config('database.connections.mariadb.isolation_level'));
    }

    // --- F2: taksit işlemleri plan üzerinden yönetilir ---

    public function test_installment_transaction_cannot_be_deleted_directly(): void
    {
        $transaction = $this->installmentTransaction();

        $this->actingAs($this->user)->deleteJson("/api/v1/transactions/{$transaction->id}")
            ->assertStatus(409)->assertJsonPath('code', 'installment_managed');

        $this->assertModelExists($transaction);
    }

    public function test_installment_transaction_amount_date_type_and_account_are_locked(): void
    {
        $transaction = $this->installmentTransaction();
        $base = ['category_id' => $this->category->id, 'type' => 'expense', 'amount' => '300.00', 'date' => '2026-03-20'];

        foreach ([['amount' => '1.00'], ['date' => '2026-03-01'], ['type' => 'income'], ['account_id' => $this->bank->id]] as $change) {
            $this->actingAs($this->user)->putJson("/api/v1/transactions/{$transaction->id}", [...$base, ...$change])
                ->assertStatus(409)->assertJsonPath('code', 'installment_managed');
        }

        $this->assertSame('300.00', $transaction->fresh()->amount->toDecimal());
    }

    public function test_installment_transaction_category_and_description_can_change(): void
    {
        $transaction = $this->installmentTransaction();
        $other = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Elektronik']);

        $this->actingAs($this->user)->putJson("/api/v1/transactions/{$transaction->id}", [
            'category_id' => $other->id, 'type' => 'expense', 'amount' => '300', 'date' => '2026-03-20',
            'description' => 'Telefon 1/3',
        ])->assertOk();

        $this->assertSame($other->id, $transaction->fresh()->category_id);
    }

    // --- F3: arşivlenen hesap geri alınabilir ---

    public function test_archived_account_can_be_restored(): void
    {
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id]);
        $this->actingAs($this->user)->deleteJson("/api/v1/accounts/{$this->bank->id}")->assertJsonPath('result', 'archived');

        $this->actingAs($this->user)->postJson("/api/v1/accounts/{$this->bank->id}/restore")
            ->assertOk()->assertJsonPath('data.archived', false);

        $this->assertNull($this->bank->fresh()->archived_at);
        $this->assertTrue(AuditLog::where('action', 'account.restored')->where('subject_id', $this->bank->id)->exists());
    }

    public function test_someone_elses_account_cannot_be_restored(): void
    {
        $other = Account::factory()->create(['archived_at' => now()]);

        $this->actingAs($this->user)->postJson("/api/v1/accounts/{$other->id}/restore")->assertNotFound();
        $this->assertNotNull($other->fresh()->archived_at);
    }

    // --- F4: tekrar kuralının hesabı başka para birimine geçerken tutar zorunlu ---

    public function test_moving_a_rule_to_an_account_in_another_currency_needs_a_new_amount(): void
    {
        $usd = Account::factory()->currency('USD')->create(['user_id' => $this->user->id, 'name' => 'Dolar']);
        $rule = $this->actingAs($this->user)->postJson('/api/v1/recurring-rules', [
            'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense',
            'amount' => '12500', 'frequency' => 'monthly', 'start_date' => '2026-04-01',
        ])->assertCreated()->json('data.id');

        $this->actingAs($this->user)->putJson("/api/v1/recurring-rules/{$rule}", ['account_id' => $usd->id])
            ->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertSame('TRY', RecurringRule::find($rule)->currency);

        $this->actingAs($this->user)->putJson("/api/v1/recurring-rules/{$rule}", ['account_id' => $usd->id, 'amount' => '400'])
            ->assertOk();
        $this->assertSame('USD', RecurringRule::find($rule)->currency);
    }

    // --- F5: bütçe uyarısı gerçekten teslim edilir ---

    public function test_alert_delivery_runs_on_the_queue_not_in_the_request(): void
    {
        Queue::fake();
        $this->budgetOf('1000');

        $this->spend('950');

        Queue::assertPushed(DeliverBudgetAlerts::class, fn (DeliverBudgetAlerts $job) => count($job->ids) === 1);
    }

    public function test_mail_failure_keeps_the_alert_pending(): void
    {
        // Bildirim kuyruğa atılıp "gönderildi" sayılmaz: gönderim burada yapılır,
        // hata yakalanır, uyarı yeniden denenir.
        $budget = $this->budgetOf('1000');
        Notification::shouldReceive('sendNow')->once()->andThrow(new RuntimeException('SMTP kapalı'));

        $this->spend('950');

        $alert = BudgetAlert::where('budget_id', $budget->id)->sole();
        $this->assertSame(BudgetAlert::PENDING, $alert->status);
        $this->assertSame(1, $alert->attempts);
    }

    public function test_alert_stuck_in_sending_after_last_attempt_becomes_failed(): void
    {
        Notification::fake();
        $budget = $this->budgetOf('1000');
        $alert = BudgetAlert::create([
            'budget_id' => $budget->id, 'threshold' => 100, 'status' => BudgetAlert::SENDING,
            'spent_minor' => 110000, 'limit_minor' => 100000, 'currency' => 'TRY',
        ]);
        $alert->forceFill(['attempts' => 5, 'claimed_at' => now()->subMinutes(30)])->save();

        $this->artisan('finance:deliver-budget-alerts')->assertSuccessful();

        $this->assertSame(BudgetAlert::FAILED, $alert->fresh()->status);
        Notification::assertNothingSent();
    }

    // --- F6: güncelleme kilitli, taze satır üzerinden yapılır ---

    public function test_update_audits_the_locked_row_not_a_stale_copy(): void
    {
        $transaction = Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '100',
        ]);
        // Başka bir istek bu arada tutarı değiştirdi.
        Transaction::whereKey($transaction->id)->update(['amount_minor' => 50000]);

        $updated = app(UpdateTransaction::class)->handle($transaction, ['description' => 'Yeni not']);

        $this->assertSame('500.00', $updated->amount->toDecimal());
        $log = AuditLog::where('action', 'transaction.updated')->sole();
        $this->assertArrayNotHasKey('amount_minor', $log->before, 'Değişmeyen tutar farkta görünmemeli.');
    }

    // --- F7: yarıda kalan Idempotency-Key kalıcı olarak kilitlemez ---

    public function test_stale_in_progress_key_can_be_taken_over(): void
    {
        $payload = ['category_id' => $this->category->id, 'type' => 'expense', 'amount' => '75.00', 'date' => '2026-03-20'];
        $key = IdempotencyKey::create([
            'user_id' => $this->user->id, 'key' => 'k-stale',
            'request_hash' => hash('sha256', 'POST api/v1/transactions '.json_encode($payload)),
        ]);
        $key->forceFill(['created_at' => now()->subMinutes(30)])->save();

        $this->actingAs($this->user)->withHeader('Idempotency-Key', 'k-stale')
            ->postJson('/api/v1/transactions', $payload)->assertCreated();

        $this->assertNotNull($key->fresh()->completed_at);
        $this->actingAs($this->user)->withHeader('Idempotency-Key', 'k-stale')
            ->postJson('/api/v1/transactions', $payload)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, Transaction::count());
    }

    public function test_stale_key_is_not_handed_to_a_different_request(): void
    {
        $key = IdempotencyKey::create([
            'user_id' => $this->user->id, 'key' => 'k-stale-2',
            'request_hash' => hash('sha256', 'POST api/v1/transactions {"amount":"1"}'),
        ]);
        $key->forceFill(['created_at' => now()->subMinutes(30)])->save();

        $this->actingAs($this->user)->withHeader('Idempotency-Key', 'k-stale-2')
            ->postJson('/api/v1/transactions', ['category_id' => $this->category->id, 'type' => 'expense', 'amount' => '75.00', 'date' => '2026-03-20'])
            ->assertUnprocessable()->assertJsonPath('code', 'idempotency_key_reused');
        $this->assertSame(0, Transaction::count());
    }

    // --- F8: "bugün" Türkiye saatine göredir ---

    public function test_business_today_follows_istanbul_time(): void
    {
        $this->afterMidnightInIstanbul();

        $this->assertSame('2026-03-20', BusinessDate::today()->toDateString());
        $this->assertSame('UTC', BusinessDate::today()->timezoneName, 'Tarih sütunlarıyla aynı saat diliminde olmalı.');
    }

    public function test_rule_starting_today_is_posted_right_after_midnight_in_turkey(): void
    {
        $this->afterMidnightInIstanbul();

        $this->actingAs($this->user)->postJson('/api/v1/recurring-rules', [
            'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense',
            'amount' => '100', 'frequency' => 'monthly', 'start_date' => '2026-03-20',
        ])->assertCreated();

        $this->assertSame(1, Transaction::whereNotNull('recurring_rule_id')->count());
    }

    public function test_purchase_dated_today_in_turkey_is_accepted(): void
    {
        $this->afterMidnightInIstanbul();
        $card = $this->card();

        $this->actingAs($this->user)->postJson('/api/v1/installment-plans', [
            'account_id' => $card->id, 'category_id' => $this->category->id,
            'amount' => '900.00', 'installment_count' => 3, 'purchase_date' => '2026-03-20',
        ])->assertCreated();
    }

    public function test_monthly_report_uses_the_turkish_month(): void
    {
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '40', 'date' => '2026-04-01',
        ]);
        // 31 Mart 22:30 UTC = 1 Nisan 01:30 Türkiye.
        $this->travelTo('2026-03-31 22:30:00');

        $expense = $this->actingAs($this->user)->getJson('/api/v1/reports/summary?period=monthly')->assertOk()->json('data.expense');
        $this->assertEquals(40, $expense);
    }

    // --- F10: ileri tarihli hareket bugünkü bakiyeye girmez ---

    public function test_future_dated_transaction_is_upcoming_not_balance(): void
    {
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '100', 'date' => '2026-03-25',
        ]);

        $this->actingAs($this->user)->getJson("/api/v1/accounts/{$this->bank->id}")
            ->assertOk()
            ->assertJsonPath('data.balance', '1000.00')
            ->assertJsonPath('data.upcoming', '-100.00');

        $forecast = $this->actingAs($this->user)->getJson('/api/v1/cashflow/forecast?days=30')->assertOk()->json('data.0');
        $this->assertSame('1000.00', $forecast['start_balance']);
        $this->assertSame('100.00', $forecast['planned_expense']);
        $this->assertContains('transaction', array_column($forecast['items'], 'source'));
    }

    // --- F11: sınırlar ---

    public function test_recurring_rules_are_limited_per_user(): void
    {
        $row = [
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount_minor' => 100, 'currency' => 'TRY', 'frequency' => 'monthly', 'interval' => 1,
            'start_date' => '2026-04-01', 'next_run_on' => '2026-04-01', 'occurrence_count' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ];
        RecurringRule::insert(array_fill(0, RecurringRule::MAX_PER_USER, $row));

        $this->actingAs($this->user)->postJson('/api/v1/recurring-rules', [
            'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense',
            'amount' => '1', 'frequency' => 'monthly', 'start_date' => '2026-04-01',
        ])->assertUnprocessable();
    }

    public function test_calendar_month_is_bounded(): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/calendar?month=1800-01')->assertUnprocessable();
        $this->actingAs($this->user)->getJson('/api/v1/calendar?month=9999-12')->assertUnprocessable();
        $this->actingAs($this->user)->getJson('/api/v1/calendar?month=2027-03')->assertOk();
    }

    // --- F13: bütçesi olan kategori silinemez ---

    public function test_category_used_only_by_a_budget_returns_conflict(): void
    {
        $this->budgetOf('500');

        $this->actingAs($this->user)->deleteJson("/api/v1/categories/{$this->category->id}")
            ->assertStatus(409)->assertJsonPath('code', 'category_in_use')
            ->assertJsonPath('message', __('web.categories.inUse', ['name' => $this->category->name]));
    }

    // --- F14: varsayılan hesap arşivlenmiş hesaba düşmez ---

    public function test_default_account_is_never_an_archived_one(): void
    {
        $user = User::factory()->create(['currency' => 'TRY']);
        $archived = Account::factory()->create(['user_id' => $user->id, 'name' => Account::DEFAULT_NAME, 'archived_at' => now()]);
        $category = Category::factory()->create(['user_id' => $user->id]);

        $id = $this->actingAs($user)->postJson('/api/v1/transactions', [
            'category_id' => $category->id, 'type' => 'expense', 'amount' => '10', 'date' => '2026-03-20',
        ])->assertCreated()->json('data.id');

        $account = Transaction::find($id)->account;
        $this->assertNotSame($archived->id, $account->id);
        $this->assertNull($account->archived_at);
        $this->assertTrue(AuditLog::where('action', 'account.created')->where('subject_id', $account->id)->exists());
    }

    // --- F15: zamanlayıcı geleceği yazmaz ---

    public function test_generate_recurring_rejects_future_and_invalid_dates(): void
    {
        $this->artisan('finance:generate-recurring', ['--date' => '2099-01-01'])->assertExitCode(2);
        $this->artisan('finance:generate-recurring', ['--date' => '2026-02-30'])->assertExitCode(2);
        $this->artisan('finance:generate-recurring', ['--date' => 'yarın'])->assertExitCode(2);
        $this->artisan('finance:generate-recurring', ['--date' => '2026-03-19'])->assertSuccessful();
    }

    // --- yardımcılar ---

    private function budgetOf(string $limit): Budget
    {
        return Budget::factory()->create([
            'user_id' => $this->user->id, 'category_id' => $this->category->id,
            'amount' => $limit, 'month' => '2026-03-01',
        ]);
    }

    private function spend(string $amount): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/transactions', [
            'account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => $amount, 'date' => '2026-03-20',
        ])->assertCreated();
    }
}
