<?php

namespace App\Actions\Goals;

use App\Domain\Money\Money;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        return DB::transaction(function () use ($goal, $data) {
            $goal = Goal::whereKey($goal->id)->lockForUpdate()->firstOrFail();
            $amount = Money::of($data['amount'], $goal->current_amount->currency);

            $this->applyToGoal($goal, $amount, 'amount');

            $contribution = GoalContribution::create([
                'goal_id' => $goal->id,
                'user_id' => $goal->user_id,
                'amount' => $amount->toDecimal(),
                'date' => $data['date'],
                'note' => $data['note'] ?? null,
                'is_opening' => $data['is_opening'] ?? false,
            ]);
            $this->audit->created('goal_contribution', $contribution);

            return $contribution;
        });
    }

    public function remove(GoalContribution $contribution): void
    {
        DB::transaction(function () use ($contribution) {
            $goal = Goal::whereKey($contribution->goal_id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($contribution);

            $this->applyToGoal($goal, $contribution->amount->negate(), 'contribution');

            $contribution->delete();
            $this->audit->deleted('goal_contribution', $contribution, $before);
        });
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
