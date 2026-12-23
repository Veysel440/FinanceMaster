<?php

namespace Tests\Feature;

use App\Actions\Recurring\SaveRecurringRule;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\RacesProcesses;
use Tests\TestCase;

/** Aynı önizlemenin iki eşzamanlı kaydı (iki sekme): satırlar bir kez yazılır (ADR 0046). */
class ImportConcurrencyTest extends TestCase
{
    use DatabaseTruncation;
    use RacesProcesses;

    protected function tearDown(): void
    {
        $this->closePeer();
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    public function test_two_imports_of_one_preview_write_the_rows_once(): void
    {
        $user = User::factory()->create(['currency' => 'TRY']);
        $account = Account::factory()->create(['user_id' => $user->id]);
        $category = Category::factory()->create(['user_id' => $user->id]);
        $this->openPeer();
        $args = ['user' => $user->id, 'account' => $account->id, 'as_of' => '0-0', 'rows' => [
            ['date' => '2026-03-01', 'type' => 'expense', 'amount' => '90.00', 'description' => 'Kahve', 'category_id' => $category->id],
        ]];

        $results = $this->race("SELECT id FROM accounts WHERE id = {$account->id} FOR UPDATE", [['import', $args], ['import', $args]]);

        $this->assertEqualsCanonicalizing([true, false], array_column($results, 'ok'));
        $this->assertContains('import_stale', array_column($results, 'code'));
        $this->assertSame(1, Transaction::count());
    }

    /** Bekleyen faturayı kullanıcı elle, ekstre de aynı anda kapatır: yalnız biri yazar (ADR 0054). */
    public function test_one_bill_is_settled_once(): void
    {
        $user = User::factory()->create(['currency' => 'TRY']);
        $account = Account::factory()->create(['user_id' => $user->id]);
        $category = Category::factory()->create(['user_id' => $user->id]);
        $due = now()->subDay()->toDateString();
        $rule = app(SaveRecurringRule::class)->create($user->id, [
            'account_id' => $account->id, 'category_id' => $category->id, 'type' => 'expense', 'amount' => '10', 'amount_varies' => true,
            'description' => 'Su', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => $due,
        ]);
        $this->openPeer();

        $results = $this->race("SELECT id FROM recurring_rules WHERE id = {$rule->id} FOR UPDATE", [
            ['recurring-pay', ['user' => $user->id, 'rule' => $rule->id, 'due' => $due, 'amount' => '75.00']],
            ['import', ['user' => $user->id, 'account' => $account->id, 'as_of' => null, 'rows' => [
                ['date' => $due, 'type' => 'expense', 'amount' => '75.00', 'description' => 'Su', 'category_id' => $category->id, 'recurring_rule_id' => $rule->id, 'recurring_occurrence_on' => $due],
            ]]],
        ]);

        $this->assertEqualsCanonicalizing([true, false], array_column($results, 'ok'), json_encode($results));
        $this->assertContains('occurrence_settled', array_column($results, 'code'));
        $this->assertSame([1, 0], [Transaction::count(), RecurringPending::count()]);
    }

    /** İçe aktarma önce hesabı, düzenli kural önce kullanıcıyı kilitler: kilitlenmede kaybeden yeniden dener. */
    public function test_import_and_a_new_recurring_rule_both_succeed(): void
    {
        $user = User::factory()->create(['currency' => 'TRY']);
        $account = Account::factory()->create(['user_id' => $user->id]);
        $category = Category::factory()->create(['user_id' => $user->id]);
        $this->openPeer();

        $results = $this->race("SELECT id FROM users WHERE id = {$user->id} FOR UPDATE", [
            ['recurring-create', ['user' => $user->id, 'data' => [
                'account_id' => $account->id, 'category_id' => $category->id, 'type' => 'expense', 'amount' => '10', 'description' => 'Aidat',
                'frequency' => 'monthly', 'interval' => 1, 'start_date' => now()->addMonth()->toDateString(),
            ]]],
            ['import', ['user' => $user->id, 'account' => $account->id, 'as_of' => '0-0', 'rows' => [
                ['date' => '2026-03-01', 'type' => 'expense', 'amount' => '90.00', 'description' => 'Kahve', 'category_id' => $category->id],
            ]]],
        ]);

        $this->assertSame([true, true], array_column($results, 'ok'), json_encode($results));
        $this->assertSame([1, 1], [Transaction::count(), RecurringRule::count()]);
    }
}
