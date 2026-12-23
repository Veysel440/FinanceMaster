<?php

namespace Tests\Feature\Console;

use App\Actions\Goals\RecordGoalContribution;
use App\Actions\Transfers\DeleteTransfer;
use App\Models\Account;
use App\Models\Goal;
use App\Models\GoalAutosaveRun;
use App\Models\GoalContribution;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Eski (ADR 0032 öncesi) ayrışmış otomatik birikim kayıtlarının salt okunur
 * raporu. Eski davranış, bağ önce boşaltılıp (eski SET NULL yabancı
 * anahtarı) kayıt eski yoldan silinerek canlandırılır.
 */
class AutosaveLegacyReportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-14 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
    }

    /** Hedef, plan ve 15 Mart'ta çalışan otomatik birikim; çalışmayı döner. */
    private function savedRun(string $title = 'Tatil', bool $transfer = true): GoalAutosaveRun
    {
        $bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
        $savings = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'savings']);
        $goal = $this->actingAs($this->user)->postJson('/api/v1/goals', [
            'title' => $title, 'target_amount' => '12000', 'end_date' => '2026-12-31',
        ])->json('data.id');
        $this->actingAs($this->user)->putJson("/api/v1/goals/{$goal}/autosave", ['mode' => 'fixed', 'amount' => '1500', 'day' => 15]
            + ($transfer ? ['from_account_id' => $bank->id, 'to_account_id' => $savings->id] : []))->assertOk();
        $this->travelTo('2026-03-15 06:00:00');
        $this->artisan('finance:run-goal-autosaves')->assertSuccessful();
        $this->travelTo('2026-03-14 10:00:00');

        return GoalAutosaveRun::where('goal_id', $goal)->firstOrFail();
    }

    /** @return array{code: int, report: array{findings: list<array<string, mixed>>, runs_without_transfer: int}} */
    private function report(): array
    {
        $code = Artisan::call('finance:autosave:legacy-report', ['--json' => true]);

        return ['code' => $code, 'report' => json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)];
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return collect(['goals', 'goal_contributions', 'transfers', 'goal_autosave_runs', 'goal_autosaves', 'audit_logs'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all()])->all();
    }

    public function test_consistent_data_reports_nothing(): void
    {
        $this->savedRun();
        $this->savedRun('Araba', transfer: false);

        ['code' => $code, 'report' => $report] = $this->report();

        $this->assertSame(0, $code);
        $this->assertSame([], $report['findings']);
        $this->assertSame(1, $report['runs_without_transfer'], 'Transfersiz plan normaldir; yalnızca sayılır.');
    }

    public function test_classifies_old_style_divergence_without_changing_anything(): void
    {
        // 1) Eski kodda transfer silinmiş: denetim izi var.
        $a = $this->savedRun('A');
        $transferA = $a->transfer_id;
        $a->update(['transfer_id' => null]);
        app(DeleteTransfer::class)->handle(Transfer::findOrFail($transferA));

        // 2) Eski kodda katkı silinmiş: denetim izi var.
        $b = $this->savedRun('B');
        $contributionB = $b->goal_contribution_id;
        $b->update(['goal_contribution_id' => null]);
        app(RecordGoalContribution::class)->remove(GoalContribution::findOrFail($contributionB));

        // 3) Katkı iz bırakmadan kaybolmuş (doğrudan SQL).
        $c = $this->savedRun('C');
        $contributionC = $c->goal_contribution_id;
        $c->update(['goal_contribution_id' => null]);
        DB::table('goal_contributions')->where('id', $contributionC)->delete();

        // 4) Transfer silinme izi bırakmadan kaybolmuş (oluşturma izi var).
        $e = $this->savedRun('E');
        $transferE = $e->transfer_id;
        $e->update(['transfer_id' => null]);
        DB::table('transfers')->where('id', $transferE)->delete();

        // 5) Eski kodda hedef silinmiş: çalışma ve katkı gitmiş, transfer kalmış.
        $d = $this->savedRun('D');
        $orphan = $d->transfer_id;
        DB::table('goal_autosave_runs')->where('id', $d->id)->delete();
        DB::table('goals')->where('id', $d->goal_id)->delete();

        $before = $this->state();
        ['code' => $code, 'report' => $report] = $this->report();

        $this->assertSame(1, $code);
        $this->assertSame($before, $this->state(), 'Rapor hiçbir kaydı değiştirmemeli.');
        $found = collect($report['findings'])->map(fn ($f) => [$f['class'], $f['evidence'], $f['run_id'], $f['record_id']])->all();
        $this->assertEqualsCanonicalizing([
            ['transfer_lost', 'deleted_later', $a->id, $transferA],
            ['contribution_lost', 'deleted_later', $b->id, $contributionB],
            ['contribution_lost', 'unknown', $c->id, null],
            ['transfer_lost', 'unknown', $e->id, $transferE],
            ['orphan_transfer', 'no_run', null, $orphan],
        ], $found);
        $this->assertSame(150000, $report['findings'][0]['amount_minor']);
    }

    public function test_run_of_a_transfer_plan_without_accounts_is_listed(): void
    {
        $run = $this->savedRun(transfer: false);
        $this->assertSame([[], 1], array_values($this->report()['report']));

        // Göçün işaretlediği plan: transfer isterdi, hesapları kalmadı.
        DB::table('goal_autosaves')->where('id', $run->goal_autosave_id)->update(['moves_money' => true]);
        $this->assertSame(['transfer_lost'], array_column($this->report()['report']['findings'], 'class'));
    }

    public function test_reversed_runs_are_not_divergence(): void
    {
        $run = $this->savedRun();
        $this->actingAs($this->user)->postJson("/api/v1/goals/{$run->goal_id}/autosave/runs/{$run->id}/reverse")->assertOk();

        $this->assertSame([], $this->report()['report']['findings']);
    }

    public function test_human_readable_output_lists_findings(): void
    {
        $run = $this->savedRun();
        $run->update(['goal_contribution_id' => null]);

        $this->artisan('finance:autosave:legacy-report')
            ->expectsOutputToContain('contribution_lost')
            ->expectsOutputToContain('Hiçbiri değiştirilmedi')
            ->assertExitCode(1);
        $this->assertTrue(Goal::whereKey($run->goal_id)->exists());
    }
}
