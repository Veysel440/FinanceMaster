<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Models\GoalContribution;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\RacesProcesses;
use Tests\TestCase;

/**
 * Otomatik birikim, geri alma ve arşivlemenin gerçek MySQL üzerinde, ayrı PHP
 * süreçleriyle yarışı (ADR 0032, kilit sırası matrisi).
 *
 * Kurgu deterministiktir: test, üçüncü bir bağlantıyla (peer) yarışın
 * düğümündeki satırı kilitler; alt süreçler başlar ve InnoDB'de "LOCK WAIT"
 * durumunda görünene kadar beklenir; sonra kilit bırakılır. Böylece işlemler
 * gerçekten aynı anda kilide çarpar. Sıra InnoDB'ye kalır; testler her iki
 * sırada da doğru olması gereken değişmezleri denetler.
 *
 * Alt süreçler commit edilmiş veriyi görmeli; bu yüzden işlem yerine tablo
 * boşaltma kullanılır.
 */
class GoalAutosaveConcurrencyTest extends TestCase
{
    use DatabaseTruncation;
    use RacesProcesses;

    private User $user;

    private Account $bank;

    private Account $savings;

    private Goal $goal;

    private GoalAutosave $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-14 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
        $this->savings = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'savings']);

        $this->goal = Goal::factory()->create([
            'user_id' => $this->user->id, 'title' => 'Tatil',
            'target_amount' => '12000', 'current_amount' => '0', 'end_date' => '2026-12-31',
        ]);
        $this->actingAs($this->user)->putJson("/api/v1/goals/{$this->goal->id}/autosave", [
            'mode' => 'fixed', 'amount' => '1500', 'day' => 15,
            'from_account_id' => $this->bank->id, 'to_account_id' => $this->savings->id,
        ])->assertOk();
        $this->plan = GoalAutosave::where('goal_id', $this->goal->id)->firstOrFail();
        $this->travelTo('2026-03-15 06:00:00');
        $this->artisan('finance:run-goal-autosaves')->assertSuccessful();
        $this->assertSame(1, GoalAutosaveRun::count(), 'Mart çalışması hazır olmalı.');

        $this->openPeer();
    }

    protected function tearDown(): void
    {
        $this->closePeer();
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    public function test_two_concurrent_reversals_of_the_same_month_apply_once(): void
    {
        $run = $this->marchRun();

        $results = $this->race("SELECT id FROM goals WHERE id = {$this->goal->id} FOR UPDATE", [
            ['reverse', ['goal' => $this->goal->id, 'run' => $run->id]],
            ['reverse', ['goal' => $this->goal->id, 'run' => $run->id]],
        ]);

        $this->assertEqualsCanonicalizing([true, false], array_column($results, 'ok'));
        $this->assertContains('autosave_already_reversed', array_column($results, 'code'));
        $this->assertState(goal: '0.00', bank: '10000.00', savings: '0.00');
        $this->assertSame(1, AuditLog::where('action', 'goal_autosave_run.reversed')->count());
        $this->assertSame(1, AuditLog::where('action', 'transfer.deleted')->count());
    }

    public function test_reversing_march_while_april_is_being_saved(): void
    {
        $run = $this->marchRun();

        $results = $this->race("SELECT id FROM goals WHERE id = {$this->goal->id} FOR UPDATE", [
            ['autosave', ['plan' => $this->plan->id, 'user' => $this->user->id, 'now' => '2026-04-15 06:00:00']],
            ['reverse', ['goal' => $this->goal->id, 'run' => $run->id]],
        ]);

        $this->assertSame([true, true], array_column($results, 'ok'));
        $this->assertSame('saved', $results[0]['result']);
        $this->assertState(goal: '1500.00', bank: '8500.00', savings: '1500.00');
        $this->assertNotNull($run->refresh()->reversed_at);
        $this->assertSame(['2026-03', '2026-04'], GoalAutosaveRun::orderBy('period')->pluck('period')->all());
    }

    public function test_manual_contribution_during_a_reversal_is_kept(): void
    {
        $run = $this->marchRun();

        $results = $this->race("SELECT id FROM goals WHERE id = {$this->goal->id} FOR UPDATE", [
            ['reverse', ['goal' => $this->goal->id, 'run' => $run->id]],
            ['contribute', ['goal' => $this->goal->id, 'amount' => '200', 'date' => '2026-03-15']],
        ]);

        $this->assertSame([true, true], array_column($results, 'ok'));
        $this->assertState(goal: '200.00', bank: '10000.00', savings: '0.00');
        $this->assertSame(1, GoalContribution::count());
    }

    public function test_account_archived_during_a_reversal_never_leaves_a_half_state(): void
    {
        $run = $this->marchRun();
        // Geri alma son hareketi silse de hesabın geçmişi kalsın: boş hesap arşivlenmez, silinirdi.
        foreach (['income', 'expense'] as $type) {
            Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->savings->id, 'type' => $type, 'amount' => '10', 'date' => '2026-03-01']);
        }

        // Geri alma hedefi ve çalışmayı alır, hesapta bekler; arşivleme de hesapta bekler.
        $results = $this->race("SELECT id FROM accounts WHERE id = {$this->savings->id} FOR UPDATE", [
            ['reverse', ['goal' => $this->goal->id, 'run' => $run->id]],
            ['archive-account', ['account' => $this->savings->id]],
        ]);

        $this->assertSame('archived', $results[1]['result']);
        if ($results[0]['ok']) {
            $this->assertState(goal: '0.00', bank: '10000.00', savings: '0.00');
        } else {
            $this->assertSame('account_archived', $results[0]['code']);
            $this->assertState(goal: '1500.00', bank: '8500.00', savings: '1500.00');
            $this->assertNull($run->refresh()->reversed_at);
        }
    }

    public function test_deleting_both_accounts_while_autosave_runs_never_writes_a_contribution_without_a_transfer(): void
    {
        // Hareketsiz hesaplı yeni plan: hesaplar arşivlenmez, gerçekten silinir.
        [$from, $to] = Account::factory()->count(2)->create(['user_id' => $this->user->id, 'opening_balance' => '10000'])->all();
        $goal = Goal::factory()->create(['user_id' => $this->user->id, 'target_amount' => '12000', 'current_amount' => '0', 'end_date' => '2026-12-31']);
        $this->actingAs($this->user)->putJson("/api/v1/goals/{$goal->id}/autosave", [
            'mode' => 'fixed', 'amount' => '100', 'day' => 20, 'from_account_id' => $from->id, 'to_account_id' => $to->id,
        ])->assertOk();
        $plan = GoalAutosave::where('goal_id', $goal->id)->firstOrFail();

        $results = $this->race("SELECT id FROM goal_autosaves WHERE id = {$plan->id} FOR UPDATE", [
            ['archive-account', ['account' => $from->id]],
            ['autosave', ['plan' => $plan->id, 'user' => $this->user->id, 'now' => '2026-03-20 06:00:00']],
            ['archive-account', ['account' => $to->id]],
        ]);

        $this->assertSame([true, true, true], array_column($results, 'ok'));
        // Birikim önce biterse transfer de yazılmıştır; hesap silindiyse hiçbir şey yazılmaz.
        $this->assertSame(
            GoalContribution::where('goal_id', $goal->id)->count(),
            Transfer::where('from_account_id', $from->id)->count(),
        );
        $this->assertTrue($plan->refresh()->movesMoney());
    }

    public function test_goal_archived_while_autosave_runs_either_saves_before_or_not_at_all(): void
    {
        $results = $this->race("SELECT id FROM goal_autosaves WHERE id = {$this->plan->id} FOR UPDATE", [
            ['autosave', ['plan' => $this->plan->id, 'user' => $this->user->id, 'now' => '2026-04-15 06:00:00']],
            ['archive-goal', ['goal' => $this->goal->id]],
        ]);

        $this->assertSame([true, true], array_column($results, 'ok'));
        $this->assertSame('archived', $results[1]['result']);
        $this->assertNotNull($this->goal->refresh()->archived_at);
        $this->assertNotNull($this->plan->refresh()->paused_at);
        // Arşivden önce biterse Nisan ayrılır, sonra çalışırsa hiçbir şey yazılmaz.
        $saved = $results[0]['result'] === 'saved';
        $this->assertSame($saved ? 2 : 1, GoalContribution::count());
        $this->assertState(
            goal: $saved ? '3000.00' : '1500.00',
            bank: $saved ? '7000.00' : '8500.00',
            savings: $saved ? '3000.00' : '1500.00',
        );
    }

    public function test_deleting_the_transfer_while_it_is_reversed_never_deletes_twice(): void
    {
        $run = $this->marchRun();
        $peer = $this->peer();

        // Geri alma bütün kilitlerini alıp transferin silinmesinde bekler.
        $peer->beginTransaction();
        $peer->select("SELECT id FROM transfers WHERE id = {$run->transfer_id} FOR UPDATE");
        $reverse = $this->start('reverse', ['goal' => $this->goal->id, 'run' => $run->id]);
        $this->waitForLockWaits(1, [$reverse]);

        // Geri alma sürerken: commit edilmiş bağ görünür, beklemeden 409.
        $during = $this->finish($this->start('delete-transfer', ['transfer' => $run->transfer_id]));
        $peer->commit();
        $this->assertTrue($this->finish($reverse)['ok']);
        // Geri alma bittikten sonra: transfer zaten silinmiş.
        $after = $this->finish($this->start('delete-transfer', ['transfer' => $run->transfer_id]));

        $this->assertSame([false, 'autosave_linked'], [$during['ok'], $during['code']]);
        $this->assertSame([false, 'not_found'], [$after['ok'], $after['code']]);
        $this->assertState(goal: '0.00', bank: '10000.00', savings: '0.00');
        $this->assertSame(1, AuditLog::where('action', 'transfer.deleted')->count());
    }

    /**
     * Gerçek kilitlenme: geri alma hedefi tutup hesabı beklerken, hesabı tutan
     * öbür işlem hedefi ister. InnoDB döngüyü görür ve daha az iş yapmış olan
     * geri almayı kurban seçer; geri alma işlemi baştan dener ve başarır.
     */
    public function test_reversal_survives_a_real_deadlock_by_retrying(): void
    {
        $run = $this->marchRun();
        // Öbür işlemi "ağır" yapan satırlar: InnoDB az iş yapmış olanı geri alır.
        $heavy = User::factory()->count(40)->create()->pluck('id')->implode(',');
        $peer = $this->peer();
        $peer->statement('SET SESSION innodb_lock_wait_timeout = 10');

        $peer->beginTransaction();
        $peer->update("UPDATE users SET remember_token = 'agir' WHERE id IN ({$heavy})");
        $peer->select("SELECT id FROM accounts WHERE id = {$this->savings->id} FOR UPDATE");
        $process = $this->start('reverse', ['goal' => $this->goal->id, 'run' => $run->id]);
        $this->waitForLockWaits(1, [$process]);

        // Döngüyü kapatan istek: hedef, geri almada kilitli.
        $peer->select("SELECT id FROM goals WHERE id = {$this->goal->id} FOR UPDATE");
        $peer->commit();

        $result = $this->finish($process);
        $this->assertTrue($result['ok'], 'Geri alma kilitlenmeden sonra yeniden denenip başarmalı.');
        $this->assertSame(2, $result['goal_locks'], 'İşlem iki kez denenmeli: ilki kilitlenme kurbanı.');
        $this->assertState(goal: '0.00', bank: '10000.00', savings: '0.00');
        $this->assertSame(1, AuditLog::where('action', 'goal_autosave_run.reversed')->count());
    }

    private function marchRun(): GoalAutosaveRun
    {
        return GoalAutosaveRun::where('period', '2026-03')->firstOrFail();
    }

    private function assertState(string $goal, string $bank, string $savings): void
    {
        // Bakiye bugüne kadarki hareketleri sayar; Nisan çalışmaları dahil olsun.
        $this->travelTo('2026-04-30 12:00:00');
        $accounts = app(AccountService::class);
        $this->assertSame([$goal, $bank, $savings], [
            Goal::findOrFail($this->goal->id)->current_amount->toDecimal(),
            $accounts->balanceOf($this->bank->refresh())->toDecimal(),
            $accounts->balanceOf($this->savings->refresh())->toDecimal(),
        ]);
        // Hedef toplamı geçerli katkıların toplamıdır; transferler bağlı çalışmalarla birebir.
        $this->assertSame(
            (int) GoalContribution::where('goal_id', $this->goal->id)->sum('amount_minor'),
            Goal::findOrFail($this->goal->id)->current_amount->minor,
        );
        $this->assertSame(Transfer::count(), GoalAutosaveRun::whereNotNull('transfer_id')->count());
    }
}
