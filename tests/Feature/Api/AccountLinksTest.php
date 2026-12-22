<?php

namespace Tests\Feature\Api;

use App\Actions\Installments\SaveInstallmentPlan;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalContribution;
use App\Models\Loan;
use App\Models\Reconciliation;
use App\Models\TransactionRule;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Debts\Loans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Hesabın bütün bağları: silme, arşivleme ve tür değişikliği (ADR 0045). */
class AccountLinksTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Account $savings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
        $this->savings = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'savings']);
        $this->actingAs($this->user);
    }

    private function loan(): Loan
    {
        return app(Loans::class)->create($this->user->id, [
            'account_id' => $this->bank->id, 'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id,
            'name' => 'İhtiyaç', 'currency' => 'TRY', 'principal_minor' => 1200000, 'installment_minor' => 120000,
            'installment_count' => 12, 'paid_count' => 0, 'opened_on' => '2027-01-10', 'first_due_on' => '2027-02-10',
        ], null, null);
    }

    /** @param  array<string, mixed>  $data */
    private function plan(array $data = []): GoalAutosave
    {
        $goal = Goal::factory()->create(['user_id' => $this->user->id, 'title' => 'Tatil', 'target_amount' => '12000', 'current_amount' => '0', 'currency' => 'TRY', 'end_date' => '2027-12-31']);
        $this->putJson("/api/v1/goals/{$goal->id}/autosave", ['mode' => 'fixed', 'amount' => '100', 'day' => 15,
            'from_account_id' => $this->bank->id, 'to_account_id' => $this->savings->id, ...$data])->assertOk();

        return GoalAutosave::where('goal_id', $goal->id)->firstOrFail();
    }

    private function runDue(string $day): void
    {
        $this->travelTo($day.' 06:00:00');
        $this->artisan('finance:run-goal-autosaves')->assertSuccessful();
    }

    public function test_account_of_a_loan_without_movements_is_archived_not_deleted(): void
    {
        $this->loan();

        $this->deleteJson("/api/v1/accounts/{$this->bank->id}")->assertOk()->assertJsonPath('result', 'archived');
        $this->assertNotNull($this->bank->refresh()->archived_at);

        // Yinelenen istek arşiv gününü ve denetim kaydını değiştirmez.
        $archivedAt = $this->bank->archived_at;
        $this->travel(5)->minutes();
        $this->deleteJson("/api/v1/accounts/{$this->bank->id}")->assertOk()->assertJsonPath('result', 'archived');
        $this->assertEquals($archivedAt, $this->bank->refresh()->archived_at);
        $this->assertSame(1, AuditLog::where('action', 'account.archived')->count());
    }

    public function test_account_of_a_loan_cannot_become_a_credit_card(): void
    {
        $loan = $this->loan();
        $this->putJson("/api/v1/accounts/{$this->bank->id}", ['type' => 'credit_card'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->put("/accounts/{$this->bank->id}", ['name' => 'Banka', 'type' => 'credit_card'])->assertSessionHasErrors('type');
        $this->assertSame('bank', $this->bank->refresh()->type);

        $this->putJson("/api/v1/accounts/{$this->bank->id}", ['type' => 'savings'])->assertOk();
        // Kapanmış kredi engel değildir.
        $loan->update(['closed_on' => '2027-01-10']);
        $this->putJson("/api/v1/accounts/{$this->bank->id}", ['type' => 'credit_card'])->assertOk();
    }

    public function test_card_with_active_installments_keeps_its_type(): void
    {
        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card']);
        app(SaveInstallmentPlan::class)->create($this->user->id, ['account_id' => $card->id, 'amount' => '300', 'installment_count' => 3,
            'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id, 'purchase_date' => '2027-01-10']);

        $this->putJson("/api/v1/accounts/{$card->id}", ['type' => 'bank'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->putJson("/api/v1/accounts/{$card->id}", ['name' => 'Yeni ad', 'type' => 'credit_card'])->assertOk();
    }

    public function test_reconciled_account_is_archived_and_its_history_stays(): void
    {
        Reconciliation::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'statement_on' => '2027-01-09', 'bank_balance_minor' => 1000000,
            'last_transaction_id' => 0, 'last_transfer_id' => 0, 'adjustment_minor' => 0, 'completed_at' => now()]);

        $this->deleteJson("/api/v1/accounts/{$this->bank->id}")->assertOk()->assertJsonPath('result', 'archived');
        $this->assertSame(1, Reconciliation::count());
    }

    public function test_deleting_an_empty_account_audits_the_rules_that_go_with_it(): void
    {
        $category = Category::factory()->create(['user_id' => $this->user->id]);
        $this->postJson('/api/v1/transaction-rules', ['name' => 'Market', 'match_type' => 'contains', 'pattern' => 'market', 'category_id' => $category->id, 'account_id' => $this->bank->id])->assertCreated();

        $this->deleteJson("/api/v1/accounts/{$this->bank->id}")->assertOk()->assertJsonPath('result', 'deleted');
        $this->assertSame(0, TransactionRule::count());
        $this->assertSame(1, AuditLog::where('action', 'transaction_rule.deleted')->count());
    }

    public function test_deleting_both_accounts_stops_the_transfer_plan_instead_of_turning_it_into_contributions(): void
    {
        $plan = $this->plan();
        $this->deleteJson("/api/v1/accounts/{$this->bank->id}")->assertOk()->assertJsonPath('result', 'deleted');
        $this->deleteJson("/api/v1/accounts/{$this->savings->id}")->assertOk()->assertJsonPath('result', 'deleted');

        $plan->refresh();
        $this->assertTrue($plan->moves_money);
        $this->assertTrue($plan->needsAccounts());
        $this->assertNotNull($plan->paused_at);
        $this->assertSame(1, $this->user->notifications()->count(), 'İlk silmede bildirim gider, ikincide plan zaten duruyordur.');

        $this->runDue('2027-01-15');
        $this->assertSame(0, GoalContribution::count());
        $this->getJson("/api/v1/goals/{$plan->goal_id}")->assertOk()
            ->assertJsonPath('data.autosave.moves_money', true)->assertJsonPath('data.autosave.needs_accounts', true);
        $this->get("/goals/{$plan->goal_id}")->assertOk()
            ->assertSee(__('goals.autosave.status.needsAccounts'))->assertSee('name="moves_money"', false)->assertDontSee('name="resume"', false);
    }

    public function test_plan_without_accounts_resumes_only_with_new_accounts_or_an_explicit_choice(): void
    {
        $plan = $this->plan();
        $this->deleteJson("/api/v1/accounts/{$this->savings->id}")->assertOk();
        $url = "/api/v1/goals/{$plan->goal_id}/autosave";
        $base = ['mode' => 'fixed', 'amount' => '100', 'day' => 15];

        $this->putJson($url, $base)->assertUnprocessable()->assertJsonValidationErrors('from_account_id');
        $this->putJson($url, [...$base, 'day' => 20, 'paused' => true])->assertOk()
            ->assertJsonPath('data.autosave.needs_accounts', true)->assertJsonPath('data.autosave.from_account_id', $this->bank->id);

        $new = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'savings']);
        $this->putJson($url, [...$base, 'from_account_id' => $this->bank->id, 'to_account_id' => $new->id])->assertOk()
            ->assertJsonPath('data.autosave.paused', false)->assertJsonPath('data.autosave.needs_accounts', false);
        $this->runDue('2027-01-15');
        $this->assertSame(1, Transfer::count());

        $this->putJson($url, [...$base, 'moves_money' => false])->assertOk()->assertJsonPath('data.autosave.moves_money', false);
        $this->runDue('2027-02-15');
        $this->assertSame([1, 2], [Transfer::count(), GoalContribution::count()]);
    }

    public function test_changing_an_account_type_stops_the_plan_at_its_next_run(): void
    {
        $plan = $this->plan();
        $this->putJson("/api/v1/accounts/{$this->savings->id}", ['type' => 'credit_card'])->assertOk();
        $this->runDue('2027-01-15');

        $this->assertSame(0, GoalContribution::count());
        $this->assertSame(GoalAutosave::ACCOUNT_UNAVAILABLE, $plan->refresh()->last_status);
        $this->assertNotNull($plan->paused_at);
    }

    public function test_contribution_only_plan_is_untouched_by_account_deletion(): void
    {
        $plan = $this->plan(['from_account_id' => null, 'to_account_id' => null]);
        $this->deleteJson("/api/v1/accounts/{$this->bank->id}")->assertOk();
        $this->runDue('2027-01-15');

        $this->assertNull($plan->refresh()->paused_at);
        $this->assertSame([0, 1], [Transfer::count(), GoalContribution::count()]);
    }
}
