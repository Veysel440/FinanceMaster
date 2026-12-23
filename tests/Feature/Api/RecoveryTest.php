<?php

namespace Tests\Feature\Api;

use App\Actions\Transactions\CreateTransaction;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\BudgetLimitExceededNotification;
use App\Services\AuditLogger;
use App\Services\BudgetAlertRelay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/**
 * Hata ve yarış senaryoları: süreç yarıda kesildiğinde veri tutarlı kalır,
 * yarım kalan iş kaybolmaz ve ikinci kez yapılmaz.
 *
 * Not: PHPUnit testleri tek veritabanı bağlantısında ve RefreshDatabase'in
 * işlemi içinde çalışır; iki gerçek eşzamanlı istek burada üretilemez.
 * Yarışlar, diğer sürecin bırakacağı durum doğrudan kurularak denenir;
 * kilit sırası ise üretilen SQL üzerinden doğrulanır.
 */
class RecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function alert(array $attributes = []): BudgetAlert
    {
        $user = User::factory()->create();
        $budget = Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => Category::factory()->create(['user_id' => $user->id])->id,
            'amount' => '1000', 'month' => now()->startOfMonth()->toDateString(),
        ]);

        return BudgetAlert::create([
            'budget_id' => $budget->id, 'threshold' => 100, 'status' => BudgetAlert::PENDING,
            'spent_minor' => 110000, 'limit_minor' => 100000, 'currency' => 'TRY', 'attempts' => 0,
            ...$attributes,
        ]);
    }

    // --- Outbox ---

    public function test_alert_claimed_by_a_crashed_worker_is_delivered_later(): void
    {
        Notification::fake();
        // Bir süreç satırı sahiplendi ve gönderemeden çöktü.
        $alert = $this->alert(['status' => BudgetAlert::SENDING, 'attempts' => 1, 'claimed_at' => now()->subMinutes(BudgetAlertRelay::STALE_MINUTES + 5)]);

        $this->artisan('finance:deliver-budget-alerts')->assertSuccessful();

        $alert->refresh();
        $this->assertSame(BudgetAlert::SENT, $alert->status);
        $this->assertSame(2, $alert->attempts);
        $this->assertNull($alert->claimed_at);
        $this->assertNotNull($alert->delivered_at);
        Notification::assertSentToTimes($alert->budget->user, BudgetLimitExceededNotification::class, 1);

        $this->artisan('finance:deliver-budget-alerts')->assertSuccessful();
        Notification::assertSentToTimes($alert->budget->user, BudgetLimitExceededNotification::class, 1);
    }

    public function test_alert_being_sent_by_another_worker_is_left_alone(): void
    {
        Notification::fake();
        $alert = $this->alert(['status' => BudgetAlert::SENDING, 'attempts' => 1, 'claimed_at' => now()->subMinute()]);

        $this->artisan('finance:deliver-budget-alerts')->assertSuccessful();

        $this->assertSame(BudgetAlert::SENDING, $alert->fresh()->status);
        $this->assertSame(1, $alert->fresh()->attempts);
        Notification::assertNothingSent();
    }

    public function test_alert_is_marked_failed_when_attempts_run_out(): void
    {
        // Yavaş sorgu kaydı kanal ister; yüklü makinede sahte günlük null dönmesin.
        Log::spy()->shouldReceive('channel')->andReturnSelf();
        Notification::shouldReceive('sendNow')->once()->andThrow(new RuntimeException('SMTP kapalı'));
        $alert = $this->alert(['attempts' => BudgetAlertRelay::MAX_ATTEMPTS - 1]);

        $this->artisan('finance:deliver-budget-alerts')->assertSuccessful();

        $this->assertSame(BudgetAlert::FAILED, $alert->fresh()->status);
        $this->assertSame(BudgetAlertRelay::MAX_ATTEMPTS, $alert->fresh()->attempts);
        Log::shouldHaveReceived('error')->once();

        // Bir daha denenmez (sendNow yalnızca bir kez beklendi).
        $this->artisan('finance:deliver-budget-alerts')->assertSuccessful();
        $this->assertSame(BudgetAlert::FAILED, $alert->fresh()->status);
    }

    public function test_slow_worker_does_not_overwrite_a_newer_claim(): void
    {
        $alert = $this->alert();
        // Gönderim sürerken satır başka bir süreç tarafından yeniden sahipleniyor.
        Notification::shouldReceive('sendNow')->once()->andReturnUsing(function () use ($alert) {
            BudgetAlert::whereKey($alert->id)->update(['claimed_at' => now()->addMinutes(30)]);
        });

        app(BudgetAlertRelay::class)->deliver();

        $this->assertSame(BudgetAlert::SENDING, $alert->fresh()->status, 'Yeni sahibin satırı ezilmemeli.');
    }

    public function test_sent_and_skipped_alerts_are_never_resent(): void
    {
        Notification::fake();
        $this->alert(['status' => BudgetAlert::SENT, 'delivered_at' => now()]);
        $this->alert(['status' => BudgetAlert::SKIPPED]);

        $this->artisan('finance:deliver-budget-alerts')->assertSuccessful();

        Notification::assertNothingSent();
    }

    // --- Idempotency ---

    public function test_exception_in_handler_releases_the_key_and_writes_nothing(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        $payload = ['category_id' => $category->id, 'type' => 'expense', 'amount' => '75.00', 'date' => now()->toDateString()];

        $this->mock(CreateTransaction::class)->shouldReceive('handle')->once()->andThrow(new RuntimeException('veritabanı koptu'));

        $this->actingAs($user)->withHeader('Idempotency-Key', 'crash-1')
            ->postJson('/api/v1/transactions', $payload)
            ->assertStatus(500);

        $this->assertSame(0, IdempotencyKey::count(), 'Anahtar serbest kalmalı.');
        $this->assertSame(0, Transaction::count());

        // Aynı anahtarla yeniden deneme gerçekten işlenir (eski yanıt tekrarlanmaz).
        $this->app->forgetInstance(CreateTransaction::class);
        $this->app->offsetUnset(CreateTransaction::class);
        $this->actingAs($user)->withHeader('Idempotency-Key', 'crash-1')
            ->postJson('/api/v1/transactions', $payload)
            ->assertCreated()
            ->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(1, Transaction::count());
    }

    public function test_completed_key_is_replayed_without_a_second_write(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        $payload = ['category_id' => $category->id, 'type' => 'expense', 'amount' => '75.00', 'date' => now()->toDateString()];

        // Diğer istek anahtarı tamamlamış; yanıt tekrarlanır ve ikinci kayıt oluşmaz.
        $this->actingAs($user)->withHeader('Idempotency-Key', 'race-1')->postJson('/api/v1/transactions', $payload)->assertCreated();
        $this->actingAs($user)->withHeader('Idempotency-Key', 'race-1')->postJson('/api/v1/transactions', $payload)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, Transaction::count());
    }

    // --- Transfer ---

    public function test_failed_transfer_rolls_back_completely(): void
    {
        $user = User::factory()->create();
        $a = Account::factory()->create(['user_id' => $user->id, 'opening_balance' => '1000']);
        $b = Account::factory()->create(['user_id' => $user->id]);

        $this->mock(AuditLogger::class)->shouldReceive('created')->andThrow(new RuntimeException('denetim kaydı yazılamadı'));

        $this->actingAs($user)->postJson('/api/v1/transfers', [
            'from_account_id' => $a->id, 'to_account_id' => $b->id, 'amount' => '250', 'date' => now()->toDateString(),
        ])->assertStatus(500);

        $this->assertSame(0, Transfer::count());
        $this->assertSame(0, AuditLog::where('action', 'like', 'transfer%')->count());
        $this->assertSame('1000.00', $this->actingAs($user)->getJson("/api/v1/accounts/{$a->id}")->json('data.balance'));
    }

    public function test_transfer_locks_both_accounts_in_id_order(): void
    {
        $user = User::factory()->create();
        $low = Account::factory()->create(['user_id' => $user->id, 'opening_balance' => '1000']);
        $high = Account::factory()->create(['user_id' => $user->id, 'opening_balance' => '1000']);

        DB::enableQueryLog();
        // Yüksek kimlikten düşüğe: kilit yine de kimlik sırasıyla alınmalı (A→B ve B→A kilitlenmesin).
        $this->actingAs($user)->postJson('/api/v1/transfers', [
            'from_account_id' => $high->id, 'to_account_id' => $low->id, 'amount' => '10', 'date' => now()->toDateString(),
        ])->assertCreated();

        $locks = array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            fn (string $sql) => str_contains($sql, 'from `accounts`') && str_contains($sql, 'for update'),
        ));
        DB::disableQueryLog();

        $this->assertCount(1, $locks, 'İki hesap tek sorguda kilitlenmeli.');
        $this->assertStringContainsString('order by `id` asc', $locks[0]);
    }
}
