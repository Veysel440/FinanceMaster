<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GoalContributionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-15 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
    }

    /** @param  array<string, mixed>  $overrides */
    private function createGoal(array $overrides = []): int
    {
        return $this->actingAs($this->user)->postJson('/api/v1/goals', [
            'title' => 'Acil durum fonu',
            'target_amount' => '12000',
            'end_date' => '2026-09-15',
            ...$overrides,
        ])->assertCreated()->json('data.id');
    }

    private function contribute(int $goalId, string $amount, string $date = '2026-03-15'): TestResponse
    {
        return $this->actingAs($this->user)->postJson("/api/v1/goals/{$goalId}/contributions", ['amount' => $amount, 'date' => $date]);
    }

    public function test_opening_amount_becomes_an_opening_contribution(): void
    {
        $id = $this->createGoal(['current_amount' => '3000']);

        $this->actingAs($this->user)->getJson("/api/v1/goals/{$id}")
            ->assertJsonPath('data.current_amount', '3000.00')
            ->assertJsonPath('data.remaining', '9000.00')
            ->assertJsonPath('data.months_left', 6)
            ->assertJsonPath('data.monthly_needed', '1500.00')
            // Açılış katkısı birikim hızına sayılmaz.
            ->assertJsonPath('data.recent_monthly', '0.00')
            ->assertJsonPath('data.on_track', false);

        $this->assertTrue(GoalContribution::where('goal_id', $id)->value('is_opening'));
    }

    public function test_contributions_update_the_saved_amount(): void
    {
        $id = $this->createGoal();

        $this->contribute($id, '1500', '2026-02-01')->assertCreated()
            ->assertJsonPath('data.amount', '1500.00')
            ->assertJsonPath('goal.current_amount', '1500.00');
        $this->contribute($id, '-250.50')->assertCreated()
            ->assertJsonPath('goal.current_amount', '1249.50');

        $this->actingAs($this->user)->getJson("/api/v1/goals/{$id}/contributions")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.amount', '-250.50');
    }

    public function test_pace_decides_on_track(): void
    {
        $id = $this->createGoal();
        // Son üç ayda 6000 → ayda 2000; kalan 6000 / 6 ay = ayda 1000 gerekir.
        $this->contribute($id, '3000', '2026-01-20');
        $this->contribute($id, '3000', '2026-03-01');

        $this->actingAs($this->user)->getJson('/api/v1/goals')
            ->assertJsonPath('data.0.recent_monthly', '2000.00')
            ->assertJsonPath('data.0.monthly_needed', '1000.00')
            ->assertJsonPath('data.0.on_track', true);
    }

    public function test_cannot_withdraw_more_than_saved(): void
    {
        $id = $this->createGoal();
        $this->contribute($id, '100');

        $this->contribute($id, '-100.01')->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertSame('100.00', Goal::find($id)->current_amount->toDecimal());
    }

    public function test_deleting_a_contribution_reverts_the_total_unless_it_goes_negative(): void
    {
        $id = $this->createGoal();
        $deposit = $this->contribute($id, '500')->json('data.id');
        $withdrawal = $this->contribute($id, '-200')->json('data.id');

        // Yatırma silinirse toplam -200 olurdu.
        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$id}/contributions/{$deposit}")
            ->assertUnprocessable()->assertJsonValidationErrors('contribution');

        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$id}/contributions/{$withdrawal}")
            ->assertOk()->assertJsonPath('goal.current_amount', '500.00');
    }

    public function test_saved_amount_cannot_be_edited_directly(): void
    {
        $id = $this->createGoal();

        $this->actingAs($this->user)->putJson("/api/v1/goals/{$id}", ['current_amount' => '9999'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_amount');
        $this->actingAs($this->user)->putJson("/api/v1/goals/{$id}", ['title' => 'Tatil'])
            ->assertOk()->assertJsonPath('data.title', 'Tatil');
    }

    public function test_zero_and_future_contributions_are_rejected(): void
    {
        $id = $this->createGoal();

        $this->contribute($id, '0')->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->contribute($id, '10', '2026-03-16')->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_goal_changes_are_audited(): void
    {
        $id = $this->createGoal();
        $this->contribute($id, '250');
        $this->actingAs($this->user)->putJson("/api/v1/goals/{$id}", ['target_amount' => '15000'])->assertOk();
        // Katkısı olan hedef silinmez, arşivlenir (ADR 0032).
        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$id}")->assertOk()->assertJsonPath('result', 'archived');

        $this->assertSame(
            ['goal.created', 'goal.contributed', 'goal_contribution.created', 'goal.updated', 'goal.archived'],
            AuditLog::orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_contribution_is_idempotent(): void
    {
        $id = $this->createGoal();
        $headers = ['Idempotency-Key' => 'katki-1'];
        $body = ['amount' => '100', 'date' => '2026-03-15'];

        $this->actingAs($this->user)->postJson("/api/v1/goals/{$id}/contributions", $body, $headers)->assertCreated();
        $this->actingAs($this->user)->postJson("/api/v1/goals/{$id}/contributions", $body, $headers)->assertCreated();

        $this->assertSame(1, GoalContribution::count());
    }

    public function test_other_users_goal_contributions_are_hidden(): void
    {
        $id = $this->createGoal();
        $cid = $this->contribute($id, '100')->json('data.id');
        $other = User::factory()->create();

        $this->actingAs($other)->getJson("/api/v1/goals/{$id}/contributions")->assertNotFound();
        $this->actingAs($other)->postJson("/api/v1/goals/{$id}/contributions", ['amount' => '1', 'date' => '2026-03-15'])->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/v1/goals/{$id}/contributions/{$cid}")->assertNotFound();
    }
}
