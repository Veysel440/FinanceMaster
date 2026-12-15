<?php

namespace App\Actions\Goals;

use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Models\Goal;
use App\Models\GoalAutosaveRun;
use App\Models\GoalContribution;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Hedefe katkı ekler ya da siler. Hedef satırı kilitlenir; katkı ve
 * hedefin biriken tutarı aynı DB işleminde yazılır, toplam hiçbir zaman
 * katkılardan sapmaz ve eksiye düşmez.
 */
class RecordGoalContribution
{
    public function __construct(private AuditLogger $audit) {}

    /** @param  array{amount: string|int|float, date: string, note?: string|null, is_opening?: bool}  $data  Eksi tutar: hedeften geri alma. */
    public function add(Goal $goal, array $data): GoalContribution
    {
        return DB::transaction(
            fn () => $this->addToLocked(Goal::whereKey($goal->id)->lockForUpdate()->firstOrFail(), $data)
        );
    }

    /**
     * Çağıranın açık DB işleminde `lockForUpdate` ile okuduğu hedefe katkı
     * ekler (otomatik birikim hedefi zaten kilitler; ikinci kilit gerekmez).
     *
     * @param  array{amount: string|int|float, date: string, note?: string|null, is_opening?: bool}  $data
     */
    public function addToLocked(Goal $goal, array $data): GoalContribution
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Katkı, hedefi kilitleyen bir DB işlemi içinde eklenir.');
        }
        $this->ensureOpen($goal);

        $amount = Money::of($data['amount'], $goal->current_amount->currency);

        $this->applyToGoal($goal, $amount, 'amount');

        // Hedef ilişkisi verilir: katkı para birimini kilitli hedeften alır (ek sorgu yok).
        $contribution = (new GoalContribution([
            'goal_id' => $goal->id,
            'user_id' => $goal->user_id,
            'amount' => $amount->toDecimal(),
            'date' => $data['date'],
            'note' => $data['note'] ?? null,
            'is_opening' => $data['is_opening'] ?? false,
        ]))->setRelation('goal', $goal);
        $contribution->save();
        $this->audit->created('goal_contribution', $contribution);

        return $contribution;
    }

    public function remove(GoalContribution $contribution): void
    {
        DB::transaction(function () use ($contribution) {
            $goal = Goal::whereKey($contribution->goal_id)->lockForUpdate()->firstOrFail();
            $this->ensureOpen($goal);
            // Kilit sırası geri almayla aynı: hedef → çalışma (ADR 0032).
            if (GoalAutosaveRun::lockedHoldingContribution($contribution->id) !== null) {
                throw new DomainConflict('autosave_linked', 'Bu katkı otomatik birikimden geldi ve bir transferle bağlı olabilir. Silmek yerine otomatik birikimi geri al.');
            }
            $before = $this->audit->snapshot($contribution);

            $this->applyToGoal($goal, $contribution->amount->negate(), 'contribution');

            $contribution->delete();
            $this->audit->deleted('goal_contribution', $contribution, $before);
        });
    }

    /** Arşivlenmiş hedefin katkı geçmişi değişmez (ADR 0032). */
    private function ensureOpen(Goal $goal): void
    {
        if ($goal->isArchived()) {
            throw new DomainConflict('goal_archived', 'Hedef arşivde. Katkı eklemek ya da silmek için önce hedefi arşivden çıkar.');
        }
    }

    /** Hedefin biriken tutarını değiştirir; sonuç eksiye düşecekse reddeder. */
    private function applyToGoal(Goal $goal, Money $change, string $field): void
    {
        $next = $goal->current_amount->plus($change);

        if ($next->isNegative()) {
            throw ValidationException::withMessages([
                $field => 'Hedefte bu kadar birikim yok; biriken tutar eksiye düşemez.',
            ]);
        }

        $before = $this->audit->snapshot($goal);
        $goal->current_amount = $next;
        $goal->save();
        $this->audit->updated('goal', $goal, $before, 'goal.contributed');
    }
}
