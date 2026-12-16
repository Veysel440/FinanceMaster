<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Models\GoalContribution;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AuditLogger;
use App\Services\Users\AccountEraser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * Otomatik birikim ile transfer ve katkı bütünlüğü (denetim bulgusu A-2,
 * ADR 0032) ve hedef arşivleme (Ş-1).
 *
 * A-2: otomatik birikimin transferi ya da katkısı tek başına silinince hedef
 * ile hesaplar sessizce ayrışıyordu. Bu testlerin ilk ikisi eski kodda 200
 * alıp ayrışmayı gösterir; şimdi 409 alır ve hiçbir şey değişmez.
 */
class GoalAutosaveIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Account $savings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-14 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
        $this->savings = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'savings']);
    }

    private function goal(): int
    {
        return $this->actingAs($this->user)->postJson('/api/v1/goals', [
            'title' => 'Tatil', 'target_amount' => '12000', 'end_date' => '2026-12-31',
        ])->assertCreated()->json('data.id');
    }

    /** Plan kurulur ve 15 Mart'ta çalışır: 1.500 TL katkı ve aynı tutarda transfer. */
    private function savedGoal(bool $transfer = true): int
    {
        $goal = $this->goal();
        $this->actingAs($this->user)->putJson("/api/v1/goals/{$goal}/autosave", ['mode' => 'fixed', 'amount' => '1500', 'day' => 15]
            + ($transfer ? ['from_account_id' => $this->bank->id, 'to_account_id' => $this->savings->id] : []))->assertOk();
        $this->runOn('2026-03-15');

        return $goal;
    }

    private function runOn(string $date): void
    {
        $this->travelTo($date.' 06:00:00');
        $this->artisan('finance:run-goal-autosaves')->assertSuccessful();
    }

    private function lastRun(int $goal): GoalAutosaveRun
    {
        return GoalAutosaveRun::where('goal_id', $goal)->orderByDesc('id')->firstOrFail();
    }

    private function reverse(int $goal, int $run, array $headers = []): TestResponse
    {
        return $this->actingAs($this->user)->postJson("/api/v1/goals/{$goal}/autosave/runs/{$run}/reverse", [], $headers);
    }

    /** @return array{0: string, 1: string, 2: string} [hedef toplamı, banka, birikim] */
    private function totals(int $goal): array
    {
        $accounts = app(AccountService::class);

        return [
            Goal::findOrFail($goal)->current_amount->toDecimal(),
            $accounts->balanceOf($this->bank->refresh())->toDecimal(),
            $accounts->balanceOf($this->savings->refresh())->toDecimal(),
        ];
    }

    // --- A-2: bağlı kayıtlar tek başına silinemez ---

    public function test_autosave_transfer_cannot_be_deleted_on_its_own(): void
    {
        $goal = $this->savedGoal();
        $run = $this->lastRun($goal);
        $before = $this->totals($goal);
        $this->assertSame(['1500.00', '8500.00', '1500.00'], $before);

        $this->actingAs($this->user)->deleteJson("/api/v1/transfers/{$run->transfer_id}")
            ->assertStatus(409)->assertJsonPath('code', 'autosave_linked');

        $this->assertSame($before, $this->totals($goal), 'Hedef ve hesaplar ayrışmamalı.');
        $this->assertTrue(Transfer::whereKey($run->transfer_id)->exists());
        $this->actingAs($this->user)->getJson('/api/v1/transfers')->assertJsonPath('data.0.autosave_goal_id', $goal);
    }

    public function test_autosave_contribution_cannot_be_deleted_on_its_own(): void
    {
        $goal = $this->savedGoal();
        $run = $this->lastRun($goal);
        $before = $this->totals($goal);

        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$goal}/contributions/{$run->goal_contribution_id}")
            ->assertStatus(409)->assertJsonPath('code', 'autosave_linked');

        $this->assertSame($before, $this->totals($goal));
        $this->actingAs($this->user)->getJson("/api/v1/goals/{$goal}/contributions")
            ->assertJsonPath('data.0.autosave_run_id', $run->id);
    }

    public function test_database_refuses_direct_deletes_that_bypass_the_api(): void
    {
        $goal = $this->savedGoal();
        $run = $this->lastRun($goal);

        foreach ([Transfer::findOrFail($run->transfer_id), GoalContribution::findOrFail($run->goal_contribution_id)] as $model) {
            try {
                DB::transaction(fn () => $model->delete());
                $this->fail(class_basename($model).' doğrudan silinebildi.');
            } catch (QueryException $e) {
                $this->assertSame('23000', $e->getCode(), 'Yabancı anahtar ihlali beklenir.');
            }
        }
        $this->assertSame(['1500.00', '8500.00', '1500.00'], $this->totals($goal));
    }

    public function test_manual_transfers_and_contributions_are_deleted_as_before(): void
    {
        $goal = $this->savedGoal();
        $transfer = $this->actingAs($this->user)->postJson('/api/v1/transfers', [
            'from_account_id' => $this->bank->id, 'to_account_id' => $this->savings->id, 'amount' => '100', 'date' => '2026-03-15',
        ])->assertCreated()->json('data.id');
        $contribution = $this->actingAs($this->user)->postJson("/api/v1/goals/{$goal}/contributions", ['amount' => '200', 'date' => '2026-03-15'])
            ->assertCreated()->json('data.id');

        $this->actingAs($this->user)->deleteJson("/api/v1/transfers/{$transfer}")->assertOk();
        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$goal}/contributions/{$contribution}")->assertOk();

        $this->assertSame(['1500.00', '8500.00', '1500.00'], $this->totals($goal));
    }

    // --- Geri alma ---

    public function test_reversal_undoes_transfer_and_contribution_together_and_keeps_the_record(): void
    {
        $goal = $this->savedGoal();
        $run = $this->lastRun($goal);
        [$transferId, $contributionId] = [$run->transfer_id, $run->goal_contribution_id];

        $this->reverse($goal, $run->id)->assertOk()
            ->assertJsonPath('data.reversible', false)
            ->assertJsonPath('data.transfer_id', null)
            ->assertJsonPath('goal.current_amount', '0.00');

        // Net etki sıfır: hedef ve iki hesap otomatik birikimden önceki hâlinde.
        $this->assertSame(['0.00', '10000.00', '0.00'], $this->totals($goal));
        $this->assertFalse(Transfer::whereKey($transferId)->exists());
        $this->assertFalse(GoalContribution::whereKey($contributionId)->exists());

        $run->refresh();
        $this->assertNotNull($run->reversed_at);
        $this->assertSame([GoalAutosave::SAVED, 150000], [$run->status, $run->amount_minor], 'Kayıt izlenebilir kalır.');
        $this->assertSame(
            ['goal_autosave_run.reversed', 'goal_contribution.deleted', 'goal.autosave_reversed', 'transfer.deleted'],
            AuditLog::where('id', '>', 0)->orderBy('id')->pluck('action')->slice(-4)->values()->all(),
        );
        $this->actingAs($this->user)->getJson("/api/v1/goals/{$goal}/autosave/runs")
            ->assertJsonPath('data.0.period', '2026-03')
            ->assertJsonPath('data.0.reversible', false)
            ->assertJsonPath('data.0.amount_minor', 150000);
    }

    public function test_reversed_month_is_never_saved_again_but_the_next_month_is(): void
    {
        $goal = $this->savedGoal();
        $this->reverse($goal, $this->lastRun($goal)->id)->assertOk();

        $this->runOn('2026-03-16');
        $this->runOn('2026-03-31');
        $this->assertSame(0, GoalContribution::where('goal_id', $goal)->count(), 'Geri alınan ay yeniden işlenmemeli.');

        $this->runOn('2026-04-15');
        $this->assertSame(['1500.00', '8500.00', '1500.00'], $this->totals($goal));
        $this->assertSame(['2026-03', '2026-04'], GoalAutosaveRun::where('goal_id', $goal)->orderBy('period')->pluck('period')->all());
    }

    public function test_the_same_run_cannot_be_reversed_twice_but_a_replayed_request_is_safe(): void
    {
        $goal = $this->savedGoal();
        $run = $this->lastRun($goal)->id;
        $key = ['Idempotency-Key' => 'geri-al-1'];

        $first = $this->reverse($goal, $run, $key)->assertOk()->json();
        // Ağ hatasından sonra aynı istek: kaydedilmiş yanıt döner, ikinci kez işlenmez.
        $this->assertSame($first, $this->reverse($goal, $run, $key)->assertOk()->json());
        // Yeni bir istek: zaten geri alınmış.
        $this->reverse($goal, $run)->assertStatus(409)->assertJsonPath('code', 'autosave_already_reversed');

        $this->assertSame(['0.00', '10000.00', '0.00'], $this->totals($goal));
    }

    public function test_a_month_without_money_cannot_be_reversed(): void
    {
        $this->bank->update(['opening_balance' => '100']);
        $goal = $this->savedGoal();
        $run = $this->lastRun($goal);
        $this->assertSame(GoalAutosave::INSUFFICIENT, $run->status);

        $this->reverse($goal, $run->id)->assertStatus(409)->assertJsonPath('code', 'autosave_not_reversible');
    }

    public function test_reversal_without_a_transfer_only_removes_the_contribution(): void
    {
        $goal = $this->savedGoal(transfer: false);
        $this->assertSame(['1500.00', '10000.00', '0.00'], $this->totals($goal));

        $this->reverse($goal, $this->lastRun($goal)->id)->assertOk();

        $this->assertSame(['0.00', '10000.00', '0.00'], $this->totals($goal));
    }

    public function test_reversal_waits_for_an_archived_account_to_be_restored(): void
    {
        $goal = $this->savedGoal();
        $this->assertSame('archived', app(AccountService::class)->remove($this->savings));

        $this->reverse($goal, $this->lastRun($goal)->id)->assertStatus(409)->assertJsonPath('code', 'account_archived');
        $this->assertSame(['1500.00', '8500.00', '1500.00'], $this->totals($goal));

        app(AccountService::class)->restore($this->savings);
        $this->reverse($goal, $this->lastRun($goal)->id)->assertOk();
    }

    public function test_a_failure_inside_the_reversal_leaves_no_partial_change(): void
    {
        $goal = $this->savedGoal();
        $run = $this->lastRun($goal);
        // Son adımda (transferin denetim kaydı) yapay hata.
        $this->app->instance(AuditLogger::class, new class extends AuditLogger
        {
            public function deleted(string $type, Model $model, array $before, ?int $userId = null): AuditLog
            {
                if ($type === 'transfer') {
                    throw new RuntimeException('yapay hata');
                }

                return parent::deleted($type, $model, $before, $userId);
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->reverse($goal, $run->id);
            $this->fail('Hata beklenirdi.');
        } catch (RuntimeException $e) {
            $this->assertSame('yapay hata', $e->getMessage());
        }

        $this->assertSame(['1500.00', '8500.00', '1500.00'], $this->totals($goal));
        $run->refresh();
        $this->assertNull($run->reversed_at);
        $this->assertNotNull($run->transfer_id);
        $this->assertTrue(GoalContribution::whereKey($run->goal_contribution_id)->exists());
    }

    public function test_runs_of_other_goals_and_users_are_not_found(): void
    {
        $goal = $this->savedGoal();
        $run = $this->lastRun($goal)->id;
        $other = $this->goal();

        $this->reverse($other, $run)->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson("/api/v1/goals/{$goal}/autosave/runs/{$run}/reverse")->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson("/api/v1/goals/{$goal}/autosave/runs")->assertNotFound();
        $this->assertSame(['1500.00', '8500.00', '1500.00'], $this->totals($goal));
    }

    // --- Ş-1: hedef arşivleme ---

    public function test_goal_with_history_is_archived_not_deleted_and_becomes_read_only(): void
    {
        $goal = $this->savedGoal();
        $run = $this->lastRun($goal);

        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$goal}")->assertOk()->assertJsonPath('result', 'archived');

        $this->assertNotNull(Goal::findOrFail($goal)->archived_at);
        $this->assertNotNull(GoalAutosave::where('goal_id', $goal)->value('paused_at'), 'Otomatik birikim durmalı.');
        $this->assertSame(1, GoalContribution::where('goal_id', $goal)->count(), 'Geçmiş korunur.');
        $this->assertTrue(Transfer::whereKey($run->transfer_id)->exists());

        $this->actingAs($this->user)->getJson('/api/v1/goals')->assertJsonCount(0, 'data');
        $this->actingAs($this->user)->getJson('/api/v1/goals?archived=1')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.archived', true);

        $this->actingAs($this->user)->postJson("/api/v1/goals/{$goal}/contributions", ['amount' => '10', 'date' => '2026-03-15'])
            ->assertStatus(409)->assertJsonPath('code', 'goal_archived');
        $this->actingAs($this->user)->putJson("/api/v1/goals/{$goal}/autosave", ['mode' => 'fixed', 'amount' => '10', 'day' => 1])
            ->assertStatus(409)->assertJsonPath('code', 'goal_archived');
        $this->reverse($goal, $run->id)->assertStatus(409)->assertJsonPath('code', 'goal_archived');

        // Arşivde ay gelse de hiçbir şey yazılmaz.
        $this->runOn('2026-04-15');
        $this->assertSame(1, GoalContribution::where('goal_id', $goal)->count());
    }

    public function test_restoring_a_goal_does_not_restart_autosave_by_itself(): void
    {
        $goal = $this->savedGoal();
        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$goal}")->assertJsonPath('result', 'archived');

        $this->actingAs($this->user)->postJson("/api/v1/goals/{$goal}/restore")->assertOk()
            ->assertJsonPath('data.archived', false)
            ->assertJsonPath('data.autosave.paused', true);
        $this->runOn('2026-04-15');
        $this->assertSame(1, GoalContribution::where('goal_id', $goal)->count(), 'Plan kendiliğinden sürmemeli.');

        // Kullanıcı açıkça sürdürür; işlenmemiş Nisan bugün ayrılır.
        $this->actingAs($this->user)->putJson("/api/v1/goals/{$goal}/autosave", [
            'mode' => 'fixed', 'amount' => '1500', 'day' => 15, 'from_account_id' => $this->bank->id, 'to_account_id' => $this->savings->id,
        ])->assertOk();
        $this->runOn('2026-04-15');
        $this->assertSame(2, GoalContribution::where('goal_id', $goal)->count());
    }

    public function test_goal_without_history_is_still_deleted(): void
    {
        $goal = $this->goal();
        // Başlangıç birikimi geçmiş sayılmaz (hesabın açılış bakiyesi gibi).
        $opening = $this->actingAs($this->user)->postJson('/api/v1/goals', [
            'title' => 'Araba', 'target_amount' => '50000', 'current_amount' => '5000', 'end_date' => '2026-12-31',
        ])->assertCreated()->json('data.id');

        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$goal}")->assertOk()->assertJsonPath('result', 'deleted');
        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$opening}")->assertOk()->assertJsonPath('result', 'deleted');

        $this->assertFalse(Goal::whereKey([$goal, $opening])->exists());
    }

    public function test_runner_does_not_save_into_an_archived_goal_even_if_the_plan_was_resumed_directly(): void
    {
        $goal = $this->savedGoal();
        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$goal}")->assertJsonPath('result', 'archived');
        // Doğrulamayı atlayan doğrudan yazım: plan yeniden açılır.
        GoalAutosave::where('goal_id', $goal)->update(['paused_at' => null, 'next_run_on' => '2026-04-15']);

        $this->runOn('2026-04-15');

        $this->assertSame(1, GoalContribution::where('goal_id', $goal)->count());
        $this->assertNotNull(GoalAutosave::where('goal_id', $goal)->value('paused_at'));
    }

    public function test_erasing_the_user_still_removes_everything_including_linked_runs(): void
    {
        $goal = $this->savedGoal();
        $this->runOn('2026-04-15');
        $this->reverse($goal, $this->lastRun($goal)->id)->assertOk();

        app(AccountEraser::class)->purgeData($this->user);

        $this->assertSame(0, GoalAutosaveRun::count() + Transfer::count() + GoalContribution::count() + Goal::count());
    }
}
