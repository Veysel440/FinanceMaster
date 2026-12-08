<?php

namespace App\Services;

use App\Actions\Goals\RecordGoalContribution;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Interface\GoalRepositoryInterface;
use App\Models\Goal;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Hedefler. Biriken tutar katkılarla değişir (RecordGoalContribution);
 * burada yalnızca başlık, hedef tutar ve son tarih yazılır. Her değişiklik
 * denetim kaydına aynı DB işleminde girer.
 */
class GoalService
{
    public function __construct(
        protected GoalRepositoryInterface $goalRepository,
        protected AuditLogger $audit,
        protected RecordGoalContribution $contributions,
    ) {}

    public function getUserGoals()
    {
        return $this->goalRepository->getByUserId(Auth::id());
    }

    /**
     * `current_amount` verilirse hedefin açılış katkısı olarak bugünün
     * tarihiyle yazılır.
     *
     * @param  array{title: string, target_amount: string|int|float, end_date: string, current_amount?: string|int|float|null}  $data
     */
    public function createGoal(array $data): Goal
    {
        return DB::transaction(function () use ($data) {
            $opening = $data['current_amount'] ?? null;
            unset($data['current_amount']);

            $goal = new Goal($data);
            $goal->user_id = (int) Auth::id();
            // Biriken tutar sıfırdan başlar; para birimi kullanıcınınki.
            $goal->current_amount = Money::zero(Currency::from((string) Auth::user()?->currency));
            $goal->save();
            $this->audit->created('goal', $goal);

            if ($opening !== null && (float) $opening > 0) {
                $this->contributions->add($goal, ['amount' => $opening, 'date' => BusinessDate::todayString(), 'is_opening' => true]);
            }

            return $goal->refresh();
        });
    }

    public function getGoal(int $id): ?Goal
    {
        return $this->goalRepository->findForUser(Auth::id(), $id);
    }

    /** @param  array{title?: string, target_amount?: string|int|float, end_date?: string}  $data */
    public function updateGoal(Goal $goal, array $data): bool
    {
        return DB::transaction(function () use ($goal, $data) {
            $before = $this->audit->snapshot($goal);
            $updated = $this->goalRepository->update($goal, $data);
            $this->audit->updated('goal', $goal, $before);

            return $updated;
        });
    }

    public function deleteGoal(Goal $goal): bool
    {
        return DB::transaction(function () use ($goal) {
            $before = $this->audit->snapshot($goal);
            $deleted = $this->goalRepository->delete($goal);
            $this->audit->deleted('goal', $goal, $before);

            return $deleted;
        });
    }
}
