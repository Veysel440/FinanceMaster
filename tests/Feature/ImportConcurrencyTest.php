<?php

namespace Tests\Feature;

use App\Actions\Installments\SaveInstallmentPlan;
use App\Actions\Recurring\SaveRecurringRule;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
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

    /** Önizlemeden sonra ekstre aynı harcamayı yazarken SMS de kaydedilir: harcama bir kez yazılır (ADR 0021). */
    public function test_a_purchase_from_the_statement_is_not_saved_again_from_the_message(): void
    {
        $user = User::factory()->create(['currency' => 'TRY']);
        $card = Account::factory()->create(['user_id' => $user->id, 'type' => 'credit_card']);
        $category = Category::factory()->create(['user_id' => $user->id]);
        $this->openPeer();

        $results = $this->race("SELECT id FROM accounts WHERE id = {$card->id} FOR UPDATE", [
            ['import', ['user' => $user->id, 'account' => $card->id, 'as_of' => '0-0', 'rows' => [
                ['date' => '2026-03-19', 'type' => 'expense', 'amount' => '1234.56', 'description' => 'MIGROS KADIKOY', 'category_id' => $category->id],
            ]]],
            ['sms', ['user' => $user->id, 'now' => '2026-03-19 12:00:00', 'as_of' => 0, 'items' => [[
                'message' => 'Sayin AYSE KAYA, ****1234 kartinizla 19.03.2026 MIGROS KADIKOY isyerinde 1.234,56 TL harcama yapilmistir.',
                'action' => 'record', 'account_id' => $card->id, 'category_id' => $category->id, 'date' => '2026-03-19',
            ]]]],
        ]);

        $this->assertSame([true, false], array_column($results, 'ok'), json_encode($results));
        $this->assertSame('items.0.as_of', $results[1]['code']);
        $this->assertSame(1, Transaction::count());
    }

    /** Taksit ve içe aktarma aynı bütçeleri ters sırayla kilitler: kaybeden taksit ertesi güne kalmaz, yeniden denenir. */
    public function test_due_installments_survive_a_deadlock_with_an_import(): void
    {
        $user = User::factory()->create(['currency' => 'TRY']);
        $bank = Account::factory()->create(['user_id' => $user->id]);
        $card = Account::factory()->create(['user_id' => $user->id, 'type' => 'credit_card']);
        $category = Category::factory()->create(['user_id' => $user->id]);
        // İçe aktarma kimlik sırasıyla (mart, şubat), taksit tarih sırasıyla (şubat, mart) kilitler.
        Budget::factory()->create(['user_id' => $user->id, 'category_id' => $category->id, 'month' => '2026-03-01', 'amount' => '10000']);
        $february = Budget::factory()->create(['user_id' => $user->id, 'category_id' => $category->id, 'month' => '2026-02-01', 'amount' => '10000']);
        $plan = app(SaveInstallmentPlan::class)->create($user->id, [
            'account_id' => $card->id, 'category_id' => $category->id, 'amount' => '300', 'installment_count' => 3, 'purchase_date' => '2026-02-05',
        ], CarbonImmutable::parse('2026-02-01'));
        // InnoDB az satır yazanı geri alır: içe aktarma büyük tutulur ki kaybeden taksit olsun.
        $rows = array_map(fn (string $date) => ['date' => $date, 'type' => 'expense', 'amount' => '5.00', 'category_id' => $category->id], [...array_fill(0, 60, '2026-03-02'), '2026-02-02']);
        $this->openPeer();

        $results = $this->race("SELECT id FROM budgets WHERE id = {$february->id} FOR UPDATE", [
            ['installment-post', ['plan' => $plan->id, 'day' => '2026-03-10']],
            ['import', ['user' => $user->id, 'account' => $bank->id, 'as_of' => null, 'rows' => $rows]],
        ]);

        $this->assertSame([2, 61], array_column($results, 'result'), json_encode($results));
        $this->assertSame([2, 63], [$plan->refresh()->posted_count, Transaction::count()]);
    }
}
