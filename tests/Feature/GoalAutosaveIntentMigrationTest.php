<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalContribution;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ADR 0045 göçü: hesabı kalmamış eski planın niyeti denetim kaydından çıkarılır.
 * Göç şema değiştirir (örtük commit); bu yüzden işlem yerine tablo boşaltma.
 */
class GoalAutosaveIntentMigrationTest extends TestCase
{
    use DatabaseTruncation;

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    public function test_plans_that_lost_both_accounts_stay_transfer_plans_and_stop_safely(): void
    {
        $this->travelTo('2026-03-14 10:00:00');
        $user = User::factory()->create(['currency' => 'TRY']);
        $account = fn () => Account::factory()->create(['user_id' => $user->id, 'opening_balance' => '10000'])->id;
        $plan = function (array $accounts) use ($user): int {
            $goal = Goal::factory()->create(['user_id' => $user->id, 'target_amount' => '12000', 'current_amount' => '0', 'currency' => 'TRY', 'end_date' => '2026-12-31']);
            $this->actingAs($user)->putJson("/api/v1/goals/{$goal->id}/autosave", ['mode' => 'fixed', 'amount' => '100', 'day' => 15, ...$accounts])->assertOk();

            return GoalAutosave::where('goal_id', $goal->id)->value('id');
        };
        $lost = $plan(['from_account_id' => $account(), 'to_account_id' => $account()]);
        $kept = $plan(['from_account_id' => $account(), 'to_account_id' => $account()]);
        $contribution = $plan([]);
        // Önce hesaplıydı, kullanıcı bilerek hesapsıza çevirdi.
        $converted = $plan(['from_account_id' => $account(), 'to_account_id' => $account()]);
        $goalId = GoalAutosave::findOrFail($converted)->goal_id;
        $this->putJson("/api/v1/goals/{$goalId}/autosave", ['mode' => 'fixed', 'amount' => '100', 'day' => 15])->assertOk();

        $migration = require database_path('migrations/2027_01_06_090000_add_moves_money_to_goal_autosaves.php');
        $migration->down();
        DB::table('goal_autosaves')->where('id', $lost)->update(['from_account_id' => null, 'to_account_id' => null]);
        $migration->up();

        $this->assertEquals(
            [$lost => 1, $kept => 1, $contribution => 0, $converted => 0],
            DB::table('goal_autosaves')->pluck('moves_money', 'id')->all(),
        );

        $this->travelTo('2026-03-15 06:00:00');
        $this->artisan('finance:run-goal-autosaves')->assertSuccessful();
        $this->assertSame(1, Transfer::count());
        $this->assertSame(3, GoalContribution::count(), 'Hesabı kaybolan plan katkı yazmaz.');
        $this->assertNotNull(GoalAutosave::findOrFail($lost)->paused_at);
        $this->assertSame('account_unavailable', GoalAutosave::findOrFail($lost)->last_status);
    }
}
