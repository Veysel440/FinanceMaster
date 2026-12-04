<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferApiTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Account, 2: Account} */
    private function twoAccounts(string $currencyB = 'TRY'): array
    {
        $user = User::factory()->create();
        $a = Account::factory()->create(['user_id' => $user->id, 'name' => 'Banka', 'opening_balance' => '1000']);
        $b = Account::factory()->create(['user_id' => $user->id, 'name' => 'Birikim', 'currency' => $currencyB]);

        return [$user, $a, $b];
    }

    private function balance(User $user, Account $account): string
    {
        return $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}")->json('data.balance');
    }

    public function test_transfer_moves_money_between_accounts(): void
    {
        [$user, $from, $to] = $this->twoAccounts();

        $this->actingAs($user)->postJson('/api/v1/transfers', [
            'from_account_id' => $from->id, 'to_account_id' => $to->id,
            'amount' => '250.75', 'date' => now()->toDateString(), 'description' => 'Birikime',
        ])
            ->assertCreated()
            ->assertJsonPath('data.amount', '250.75')
            ->assertJsonPath('data.from_account', 'Banka')
            ->assertJsonPath('data.to_account', 'Birikim');

        $this->assertSame('749.25', $this->balance($user, $from));
        $this->assertSame('250.75', $this->balance($user, $to));
    }

    public function test_transfer_is_neither_income_nor_expense(): void
    {
        [$user, $from, $to] = $this->twoAccounts();
        $category = Category::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->postJson('/api/v1/transactions', [
            'account_id' => $from->id, 'category_id' => $category->id, 'type' => 'expense',
            'amount' => '40', 'date' => now()->toDateString(),
        ])->assertCreated();
        $this->actingAs($user)->postJson('/api/v1/transfers', [
            'from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '500', 'date' => now()->toDateString(),
        ])->assertCreated();

        $this->actingAs($user)->getJson('/api/v1/reports/summary?period=monthly')
            ->assertOk()
            ->assertJsonPath('data.income', '0.00')
            ->assertJsonPath('data.expense', '40.00');
    }

    public function test_cannot_transfer_between_different_currencies(): void
    {
        [$user, $from, $to] = $this->twoAccounts('USD');

        $this->actingAs($user)->postJson('/api/v1/transfers', [
            'from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '10', 'date' => now()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('to_account_id');

        $this->assertSame(0, Transfer::count());
    }

    public function test_cannot_transfer_to_same_account(): void
    {
        [$user, $from] = $this->twoAccounts();

        $this->actingAs($user)->postJson('/api/v1/transfers', [
            'from_account_id' => $from->id, 'to_account_id' => $from->id, 'amount' => '10', 'date' => now()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('to_account_id');
    }

    public function test_cannot_transfer_into_another_users_account(): void
    {
        [$user, $from] = $this->twoAccounts();
        $foreign = Account::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/transfers', [
            'from_account_id' => $from->id, 'to_account_id' => $foreign->id, 'amount' => '10', 'date' => now()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('to_account_id');

        $this->assertSame(0, Transfer::count());
    }

    public function test_deleting_transfer_restores_balances(): void
    {
        [$user, $from, $to] = $this->twoAccounts();

        $id = $this->actingAs($user)->postJson('/api/v1/transfers', [
            'from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '300', 'date' => now()->toDateString(),
        ])->json('data.id');

        $this->actingAs($user)->deleteJson("/api/v1/transfers/{$id}")->assertOk();

        $this->assertSame('1000.00', $this->balance($user, $from));
        $this->assertSame('0.00', $this->balance($user, $to));
    }

    public function test_other_users_transfer_cannot_be_deleted(): void
    {
        [$owner, $from, $to] = $this->twoAccounts();
        $id = $this->actingAs($owner)->postJson('/api/v1/transfers', [
            'from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '5', 'date' => now()->toDateString(),
        ])->json('data.id');

        $this->actingAs(User::factory()->create())->deleteJson("/api/v1/transfers/{$id}")->assertNotFound();
        $this->assertSame(1, Transfer::count());
    }
}
