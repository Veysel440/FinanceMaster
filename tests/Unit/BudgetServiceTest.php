<?php

namespace Tests\Unit;

use App\Actions\Transactions\CreateTransaction;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\BudgetLimitExceededNotification;
use App\Services\BudgetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BudgetServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_income_transaction_is_a_noop(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $transaction = Transaction::factory()->income()->create([
            'user_id' => $user->id,
        ]);

        $this->assertSame([], app(BudgetService::class)->recordCrossedThresholds($transaction));
        Notification::assertNothingSent();
    }

    public function test_exceeded_budget_sends_notification(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        // 1000 TL bütçe
        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'amount' => 1000,
            'month' => now()->startOfMonth()->format('Y-m-d'),
        ]);

        // Toplam 1200 TL harcama -> 200 TL aşım
        Transaction::factory()->count(12)->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => 100,
            'date' => now()->format('Y-m-d'),
        ]);

        app(CreateTransaction::class)->handle($user->id, [
            'category_id' => $category->id, 'type' => 'expense', 'amount' => '10', 'date' => now()->format('Y-m-d'),
        ]);

        Notification::assertSentTo($user, BudgetLimitExceededNotification::class, fn ($n) => $n->threshold === 100);
    }

    public function test_viewing_budget_status_does_not_send_notification(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        $budget = Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'amount' => 100,
            'month' => now()->startOfMonth()->format('Y-m-d'),
        ]);

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => 500,
            'date' => now()->format('Y-m-d'),
        ]);

        $this->actingAs($user);
        $status = app(BudgetService::class)->checkBudgetStatus($budget->id);

        $this->assertSame('exceeded', $status['status']);
        Notification::assertNothingSent();
    }

    public function test_within_budget_does_not_send_notification(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        Budget::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'amount' => 5000,
            'month' => now()->startOfMonth()->format('Y-m-d'),
        ]);

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => 100,
            'date' => now()->format('Y-m-d'),
        ]);

        app(CreateTransaction::class)->handle($user->id, [
            'category_id' => $category->id, 'type' => 'expense', 'amount' => '100', 'date' => now()->format('Y-m-d'),
        ]);

        Notification::assertNothingSent();
    }
}
