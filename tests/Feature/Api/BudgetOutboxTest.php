<?php

namespace Tests\Feature\Api;

use App\Actions\Transactions\CreateTransaction;
use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\BudgetLimitExceededNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use RuntimeException;
use Tests\TestCase;

class BudgetOutboxTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Category, 2: Budget} */
    private function budget(string $limit = '1000'): array
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        $budget = Budget::factory()->create([
            'user_id' => $user->id, 'category_id' => $category->id,
            'amount' => $limit, 'month' => now()->startOfMonth()->toDateString(),
        ]);

        return [$user, $category, $budget];
    }

    private function spend(User $user, Category $category, string $amount): void
    {
        app(CreateTransaction::class)->handle($user->id, [
            'category_id' => $category->id, 'type' => 'expense', 'amount' => $amount, 'date' => now()->toDateString(),
        ]);
    }

    public function test_alert_is_written_to_outbox_and_delivered_after_commit(): void
    {
        Notification::fake();
        [$user, $category, $budget] = $this->budget();

        $this->spend($user, $category, '850');

        $alert = BudgetAlert::where('budget_id', $budget->id)->sole();
        $this->assertSame(BudgetAlert::SENT, $alert->status);
        $this->assertSame(85000, $alert->spent_minor);
        $this->assertSame(100000, $alert->limit_minor);
        Notification::assertSentToTimes($user, BudgetLimitExceededNotification::class, 1);
    }

    public function test_crossing_both_thresholds_at_once_notifies_only_the_highest(): void
    {
        Notification::fake();
        [$user, $category, $budget] = $this->budget();

        $this->spend($user, $category, '1200');

        $this->assertSame(
            [80 => BudgetAlert::SKIPPED, 100 => BudgetAlert::SENT],
            BudgetAlert::where('budget_id', $budget->id)->orderBy('threshold')->pluck('status', 'threshold')->all(),
        );
        Notification::assertSentToTimes($user, BudgetLimitExceededNotification::class, 1);
        Notification::assertSentTo($user, BudgetLimitExceededNotification::class, fn ($n) => $n->threshold === 100);
    }

    public function test_rolled_back_expense_leaves_no_alert_and_sends_nothing(): void
    {
        Notification::fake();
        [$user, $category, $budget] = $this->budget();

        try {
            DB::transaction(function () use ($user, $category) {
                $this->spend($user, $category, '900');

                throw new RuntimeException('Sonraki adım başarısız oldu.');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, BudgetAlert::where('budget_id', $budget->id)->count());
        Notification::assertNothingSent();
    }

    public function test_failed_delivery_stays_pending_and_is_retried_by_the_scheduler(): void
    {
        [$user, $category, $budget] = $this->budget();

        // Gönderim kanalı geçici olarak çöküyor.
        Notification::shouldReceive('sendNow')->once()->andThrow(new RuntimeException('SMTP kapalı'));
        $this->spend($user, $category, '950');

        $alert = BudgetAlert::where('budget_id', $budget->id)->sole();
        $this->assertSame(BudgetAlert::PENDING, $alert->status);
        $this->assertSame(1, $alert->attempts);
        $this->assertSame(1, Transaction::count(), 'Bildirim hatası işlemi geri almamalı.');

        Notification::swap(new NotificationFake);
        $this->artisan('finance:deliver-budget-alerts')->assertSuccessful();

        $this->assertSame(BudgetAlert::SENT, $alert->fresh()->status);
        Notification::assertSentToTimes($user, BudgetLimitExceededNotification::class, 1);

        // İkinci çalıştırma aynı uyarıyı tekrar göndermez.
        $this->artisan('finance:deliver-budget-alerts')->assertSuccessful();
        Notification::assertSentToTimes($user, BudgetLimitExceededNotification::class, 1);
    }

    public function test_expenses_in_another_currency_do_not_count_toward_the_budget(): void
    {
        Notification::fake();
        [$user, $category, $budget] = $this->budget('100');
        $usd = Account::factory()->create(['user_id' => $user->id, 'currency' => 'USD']);

        app(CreateTransaction::class)->handle($user->id, [
            'account_id' => $usd->id, 'category_id' => $category->id, 'type' => 'expense',
            'amount' => '5000', 'date' => now()->toDateString(),
        ]);

        $this->actingAs($user)->getJson("/api/v1/budgets/{$budget->id}")
            ->assertOk()
            ->assertJsonPath('data.status.spent', '0.00')
            ->assertJsonPath('data.status.status', 'ok');
        Notification::assertNothingSent();

        $this->actingAs($user)->getJson('/api/v1/reports/summary?period=monthly')
            ->assertJsonPath('data.expense', '0.00')
            ->assertJsonPath('data.currency', 'TRY');
    }
}
