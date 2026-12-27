<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountApiTest extends TestCase
{
    use RefreshDatabase;

    private function expense(User $user, Account $account, string $amount, string $type = 'expense'): void
    {
        $category = Category::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user)->postJson('/api/v1/transactions', [
            'account_id' => $account->id, 'category_id' => $category->id, 'type' => $type,
            'amount' => $amount, 'date' => now()->toDateString(),
        ])->assertCreated();
    }

    public function test_creates_account_in_user_currency_with_opening_balance(): void
    {
        $user = User::factory()->create(['currency' => 'EUR']);

        $this->actingAs($user)->postJson('/api/v1/accounts', [
            'name' => 'Maaş hesabı', 'type' => 'bank', 'opening_balance' => '1250.50',
        ])
            ->assertCreated()
            ->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('data.opening_balance', '1250.50')
            ->assertJsonPath('data.balance', '1250.50');

        $this->assertDatabaseHas('accounts', ['user_id' => $user->id, 'opening_balance_minor' => 125050]);
    }

    public function test_balance_is_opening_plus_income_minus_expense(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id, 'opening_balance' => '1000']);

        $this->expense($user, $account, '0.10');
        $this->expense($user, $account, '0.20');
        $this->expense($user, $account, '500', 'income');

        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}")
            ->assertOk()
            ->assertJsonPath('data.balance', '1499.70');
    }

    public function test_transaction_without_account_goes_to_default_account(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->postJson('/api/v1/transactions', [
            'category_id' => $category->id, 'type' => 'expense', 'amount' => '42', 'date' => now()->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('data.account', Account::DEFAULT_NAME)
            ->assertJsonPath('data.currency', 'TRY');

        $this->assertSame(1, Account::where('user_id', $user->id)->count());
    }

    public function test_cannot_book_transaction_to_another_users_account(): void
    {
        $user = User::factory()->create();
        $foreign = Account::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->postJson('/api/v1/transactions', [
            'account_id' => $foreign->id, 'category_id' => $category->id, 'type' => 'expense',
            'amount' => '10', 'date' => now()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('account_id');
    }

    public function test_cannot_book_transaction_to_archived_account(): void
    {
        $user = User::factory()->create();
        $archived = Account::factory()->archived()->create(['user_id' => $user->id]);
        $category = Category::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->postJson('/api/v1/transactions', [
            'account_id' => $archived->id, 'category_id' => $category->id, 'type' => 'expense',
            'amount' => '10', 'date' => now()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('account_id');
    }

    public function test_account_with_movements_is_archived_not_deleted(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);
        $this->expense($user, $account, '10');

        $this->actingAs($user)->deleteJson("/api/v1/accounts/{$account->id}")
            ->assertOk()
            ->assertJsonPath('result', 'archived');

        $this->assertNotNull($account->fresh()->archived_at);
        $this->actingAs($user)->getJson('/api/v1/accounts')->assertJsonCount(0, 'data');
        $this->actingAs($user)->getJson('/api/v1/accounts?archived=1')->assertJsonCount(1, 'data');
    }

    public function test_empty_account_is_deleted(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->deleteJson("/api/v1/accounts/{$account->id}")
            ->assertOk()
            ->assertJsonPath('result', 'deleted');

        $this->assertModelMissing($account);
    }

    public function test_currency_cannot_be_changed(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->putJson("/api/v1/accounts/{$account->id}", ['currency' => 'USD'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('currency');
    }

    public function test_other_users_account_is_not_found(): void
    {
        $user = User::factory()->create();
        $foreign = Account::factory()->create();

        $this->actingAs($user)->getJson("/api/v1/accounts/{$foreign->id}")->assertNotFound();
        $this->actingAs($user)->deleteJson("/api/v1/accounts/{$foreign->id}")->assertNotFound();
        $this->assertModelExists($foreign);
    }

    public function test_amount_with_more_than_two_decimals_is_rejected(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->postJson('/api/v1/transactions', [
            'category_id' => $category->id, 'type' => 'expense', 'amount' => '10.005', 'date' => now()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->assertSame(0, Transaction::count());
    }

    /** Telefonda tarayıcının alan denetimi yoktur: iletiyi kullanıcı görür. */
    public function test_card_field_errors_name_the_field_in_turkish(): void
    {
        $user = User::factory()->create(['locale' => 'tr']);

        $this->actingAs($user)->postJson('/api/v1/accounts', ['name' => 'Kart', 'type' => 'credit_card', 'statement_day' => 40, 'card_last_four' => '12'])
            ->assertStatus(422)
            ->assertJsonPath('errors.statement_day.0', 'Hesap kesim günü en fazla 31 olabilir.')
            ->assertJsonPath('errors.card_last_four.0', 'Kartın son 4 hanesi geçerli biçimde değil.');
    }
}
