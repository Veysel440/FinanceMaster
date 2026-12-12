<?php

namespace App\Services;

use App\Actions\Goals\RecordGoalContribution;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Interface\GoalRepositoryInterface;
use App\Models\Goal;
use App\Models\GoalAutosave;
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

    /** Açık hedefler; `$includeArchived` ile arşivdekiler de (sonda). */
    public function getUserGoals(bool $includeArchived = false)
    {
        return $this->goalRepository->getByUserId(Auth::id(), $includeArchived);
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

    /**
     * Katkı (başlangıç birikimi hariç) ya da otomatik birikim geçmişi olan hedef silinmez, arşivlenir
     * (ADR 0032, hesaplardaki gibi): geçmiş ve denetim izi kalır, otomatik
     * birikim durur. Geçmişi olmayan hedef gerçekten silinir. Kullanıcının
     * tüm verisinin silinmesi (ADR 0015) bu yoldan geçmez.
     *
     * Kilit sırası çalıştırıcıyla aynı: plan → hedef. Arşivleme ile aynı anda
     * çalışan otomatik birikim ya önce biter ya da durmuş planı görür.
     *
     * @return 'archived'|'deleted'
     */
    public function removeGoal(Goal $goal): string
    {
        return DB::transaction(function () use ($goal) {
            $plan = GoalAutosave::where('goal_id', $goal->id)->lockForUpdate()->first();
            $locked = Goal::whereKey($goal->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($locked);

            // Başlangıç birikimi, hesabın açılış bakiyesi gibi geçmiş sayılmaz.
            $hasHistory = $locked->contributions()->where('is_opening', false)->exists() || $locked->autosaveRuns()->exists();
            if (! $hasHistory) {
                $this->goalRepository->delete($locked);
                $this->audit->deleted('goal', $locked, $before);

                return 'deleted';
            }

            if ($locked->archived_at === null) {
                $locked->archived_at = now()->toImmutable();
                $locked->save();
                $this->audit->updated('goal', $locked, $before, 'goal.archived');
            }
            if ($plan !== null && $plan->paused_at === null) {
                // Plan durur; hedef arşivden çıkınca kendiliğinden sürmez.
                $planBefore = $this->audit->snapshot($plan);
                $plan->paused_at = now()->toImmutable();
                $plan->save();
                $this->audit->updated('goal_autosave', $plan, $planBefore, 'goal_autosave.paused');
            }

            return 'archived';
        });
    }

    /**
     * Arşivlenen hedefi geri açar. Otomatik birikim duraklatılmış kalır;
     * sürdürmek kullanıcının açık işlemidir (PUT /goals/{goal}/autosave).
     */
    public function restoreGoal(Goal $goal): Goal
    {
        return DB::transaction(function () use ($goal) {
            $locked = Goal::whereKey($goal->id)->lockForUpdate()->firstOrFail();
            if ($locked->archived_at === null) {
                return $locked; // Zaten açık: tekrar istek güvenli.
            }

            $before = $this->audit->snapshot($locked);
            $locked->archived_at = null;
            $locked->save();
            $this->audit->updated('goal', $locked, $before, 'goal.restored');

            return $locked;
        });
    }
}
