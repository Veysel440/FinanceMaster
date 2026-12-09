<?php

namespace Tests\Feature\Api;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\BudgetLimitExceededNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BudgetIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function expense(User $user, Category $category, string|float $amount): void
    {
        Transaction::factory()->create([
            'user_id' => $user->id, 'category_id' => $category->id,
            'type' => 'expense', 'amount' => $amount, 'date' => now()->toDateString(),
        ]);
    }

    public function test_budget_spending_counts_only_the_owners_expenses_on_shared_default_category(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $market = Category::factory()->default()->create(['name' => 'Market']);

        Budget::factory()->create([
            'user_id' => $alice->id, 'category_id' => $market->id,
            'amount' => 1000, 'month' => now()->startOfMonth()->toDateString(),
        ]);

        $this->expense($alice, $market, 200);
        $this->expense($bob, $market, 5000); // Başka kullanıcının harcaması sayılmamalı.

        $this->actingAs($alice)->getJson('/api/v1/budgets')
            ->assertOk()
            ->assertJsonPath('data.0.status.spent', '200.00')
            ->assertJsonPath('data.0.status.remaining', '800.00')
            ->assertJsonPath('data.0.status.status', 'ok');
    }

    public function test_money_is_exact_decimal_not_float(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        Budget::factory()->create([
            'user_id' => $user->id, 'category_id' => $category->id,
            'amount' => '0.30', 'month' => now()->startOfMonth()->toDateString(),
        ]);

        $this->expense($user, $category, '0.10');
        $this->expense($user, $category, '0.20');

        // float ile 0.1 + 0.2 = 0.30000000000000004 olur ve "aşıldı" görünürdü.
        $this->actingAs($user)->getJson('/api/v1/budgets')
            ->assertJsonPath('data.0.status.spent', '0.30')
            ->assertJsonPath('data.0.status.remaining', '0.00')
            ->assertJsonPath('data.0.status.status', 'ok');
    }

    public function test_second_budget_for_same_category_and_month_is_rejected(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        $payload = ['category_id' => $category->id, 'amount' => 500, 'month' => now()->format('Y-m')];

        $this->actingAs($user)->postJson('/api/v1/budgets', $payload)->assertCreated();
        $this->actingAs($user)->postJson('/api/v1/budgets', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('month');

        $this->assertSame(1, Budget::count());
    }

    public function test_updating_budget_with_unchanged_values_succeeds(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        $budget = Budget::factory()->create([
            'user_id' => $user->id, 'category_id' => $category->id,
            'amount' => 500, 'month' => now()->startOfMonth()->toDateString(),
        ]);

        // Eskiden etkilenen satır 0 olduğu için 400 "güncellenemedi" dönüyordu.
        $this->actingAs($user)->putJson("/api/v1/budgets/{$budget->id}", [
            'category_id' => $category->id, 'amount' => 500, 'month' => now()->format('Y-m'),
        ])->assertOk();
    }

    public function test_threshold_alerts_are_sent_once_each(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        Budget::factory()->create([
            'user_id' => $user->id, 'category_id' => $category->id,
            'amount' => 1000, 'month' => now()->startOfMonth()->toDateString(),
        ]);

        $add = fn (int $amount) => $this->actingAs($user)->postJson('/api/v1/transactions', [
            'category_id' => $category->id, 'type' => 'expense',
            'amount' => $amount, 'date' => now()->toDateString(),
        ])->assertCreated();

        $add(500);  // %50: uyarı yok
        Notification::assertNothingSent();

        $add(350);  // %85: %80 uyarısı
        $add(50);   // %90: tekrar yok
        Notification::assertSentToTimes($user, BudgetLimitExceededNotification::class, 1);
        Notification::assertSentTo($user, BudgetLimitExceededNotification::class, fn ($n) => $n->threshold === 80 && $n->toArray($user)['url'] === '/budgets');

        $add(200);  // %110: aşım uyarısı
        $add(100);  // %120: tekrar yok
        Notification::assertSentToTimes($user, BudgetLimitExceededNotification::class, 2);
        Notification::assertSentTo($user, BudgetLimitExceededNotification::class, fn ($n) => $n->threshold === 100);
    }

    public function test_jumping_past_limit_sends_only_the_exceeded_alert(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        Budget::factory()->create([
            'user_id' => $user->id, 'category_id' => $category->id,
            'amount' => 100, 'month' => now()->startOfMonth()->toDateString(),
        ]);

        $this->actingAs($user)->postJson('/api/v1/transactions', [
            'category_id' => $category->id, 'type' => 'expense',
            'amount' => 150, 'date' => now()->toDateString(),
        ])->assertCreated();

        Notification::assertSentToTimes($user, BudgetLimitExceededNotification::class, 1);
        Notification::assertSentTo($user, BudgetLimitExceededNotification::class, fn ($n) => $n->threshold === 100);
    }

    public function test_category_can_be_renamed_to_its_own_name(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id, 'name' => 'Kira']);

        // Kural yanlış rota parametresini okuduğu için kendi adı "zaten var" sayılıyordu.
        $this->actingAs($user)->putJson("/api/v1/categories/{$category->id}", ['name' => 'Kira'])
            ->assertOk();
    }

    public function test_category_with_transactions_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        $this->expense($user, $category, 10);

        $this->actingAs($user)->deleteJson("/api/v1/categories/{$category->id}")->assertStatus(409);
        $this->assertModelExists($category);
    }

    public function test_validation_messages_follow_user_locale(): void
    {
        $user = User::factory()->create(['locale' => 'tr']);

        $this->actingAs($user)->postJson('/api/v1/budgets', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'Tutar zorunlu.');
    }
}
