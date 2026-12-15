<?php

namespace App\Actions\Goals;

use App\Exceptions\DomainConflict;
use App\Models\Account;
use App\Models\Goal;
use App\Models\GoalAutosaveRun;
use App\Models\GoalContribution;
use App\Models\Transfer;
use App\Services\AuditLogger;
use App\Services\FinancialLogger;
use Illuminate\Support\Facades\DB;

/**
 * Otomatik birikimin bir ayını geri alır (ADR 0032): çalışmanın katkısı ve
 * varsa transferi tek DB işleminde silinir, hedefin biriken tutarı katkı
 * kadar azalır, çalışma kaydı "geri alındı" işaretiyle kalır. Aynı ay
 * yeniden işlenmez: (hedef, ay) kaydı durduğu için çalıştırıcı o ayı atlar.
 *
 * Kilit sırası çalıştırıcıyla aynıdır: hedef → hesaplar (kimlik sırasıyla).
 * Plan kilitlenmez (değişmez). Çalışma satırı hedef kilidinin altında okunur;
 * aynı çalışmayı aynı anda iki kez geri alan istekten biri 409 alır.
 * Kilit altındayken dış servis çağrılmaz; finansal günlük commit'ten sonra.
 */
class ReverseGoalAutosave
{
    /** Kilitlenme (deadlock) ya da kilit bekleme aşımında işlemin en çok deneme sayısı. */
    private const ATTEMPTS = 3;

    public function __construct(
        private AuditLogger $audit,
        private FinancialLogger $log,
    ) {}

    public function handle(Goal $goal, int $runId): GoalAutosaveRun
    {
        [$run, $transferId] = DB::transaction(function () use ($goal, $runId) {
            $locked = Goal::whereKey($goal->id)->lockForUpdate()->firstOrFail();
            if ($locked->isArchived()) {
                throw new DomainConflict('goal_archived', 'Hedef arşivde. Geri almak için önce hedefi arşivden çıkar.');
            }

            $run = GoalAutosaveRun::where('goal_id', $locked->id)->whereKey($runId)->lockForUpdate()->first();
            if ($run === null) {
                throw new DomainConflict('autosave_run_missing', 'Otomatik birikim kaydı bulunamadı.');
            }
            if ($run->reversed_at !== null) {
                throw new DomainConflict('autosave_already_reversed', 'Bu otomatik birikim zaten geri alındı.');
            }
            if (! $run->isReversible() || $run->goal_contribution_id === null) {
                throw new DomainConflict('autosave_not_reversible', 'Bu ay hedefe para ayrılmadı; geri alınacak bir şey yok.');
            }

            $contribution = GoalContribution::whereKey($run->goal_contribution_id)->firstOrFail();
            $transfer = $run->transfer_id === null ? null : Transfer::whereKey($run->transfer_id)->firstOrFail();
            if ($transfer !== null) {
                $this->lockAccounts($transfer);
            }

            $runBefore = $this->audit->snapshot($run);
            // Önce bağ çözülür (RESTRICT yabancı anahtar), sonra kayıtlar silinir.
            $run->reversed_at = now()->toImmutable();
            $run->goal_contribution_id = null;
            $run->transfer_id = null;
            $run->save();
            $this->audit->updated('goal_autosave_run', $run, $runBefore, 'goal_autosave_run.reversed', $locked->user_id);

            $this->removeContribution($locked, $contribution);
            if ($transfer !== null) {
                $before = $this->audit->snapshot($transfer);
                $transfer->delete();
                $this->audit->deleted('transfer', $transfer, $before);
            }

            return [$run, $transfer?->id];
        }, self::ATTEMPTS);

        if ($transferId !== null) {
            $this->log->transferDeleted($goal->user_id, $transferId);
        }

        return $run;
    }

    /**
     * Transferin iki hesabı kimlik sırasıyla kilitlenir (CreateTransfer ve
     * çalıştırıcıyla aynı sıra). Arşivlenmiş hesabın bakiyesi geri almayla
     * sessizce değişmesin: önce hesap arşivden çıkarılmalı.
     */
    private function lockAccounts(Transfer $transfer): void
    {
        $accounts = Account::whereIn('id', [$transfer->from_account_id, $transfer->to_account_id])
            ->orderBy('id')->lockForUpdate()->get();
        if ($accounts->contains(fn (Account $a) => $a->isArchived())) {
            throw new DomainConflict('account_archived', 'Transferin hesaplarından biri arşivde. Geri almak için önce hesabı arşivden çıkar.');
        }
    }

    /** Katkı silinir, hedefin biriken tutarı aynı kilit altında azalır (eksiye düşmez). */
    private function removeContribution(Goal $goal, GoalContribution $contribution): void
    {
        $next = $goal->current_amount->minus($contribution->amount);
        if ($next->isNegative()) {
            // Katkılar hedefin toplamıdır; eksiye düşmesi kaydın zaten ayrıştığını gösterir.
            throw new DomainConflict('goal_total_mismatch', 'Hedefin biriken tutarı katkılarla uyuşmuyor; geri alma yapılmadı.');
        }

        $before = $this->audit->snapshot($contribution);
        $contribution->delete();
        $this->audit->deleted('goal_contribution', $contribution, $before);

        $goalBefore = $this->audit->snapshot($goal);
        $goal->current_amount = $next;
        $goal->save();
        $this->audit->updated('goal', $goal, $goalBefore, 'goal.autosave_reversed');
    }
}
