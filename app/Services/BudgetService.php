<?php

namespace App\Services;

use App\Interface\BudgetRepositoryInterface;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Transaction;
use App\Notifications\BudgetLimitExceededNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;

class BudgetService
{
    /** Uyarı eşikleri (yüzde). Her eşik bir bütçe için en fazla bir kez bildirilir. */
    public const THRESHOLDS = [80, 100];

    public function __construct(
        protected BudgetRepositoryInterface $budgetRepository,
        protected FinancialLogger $financialLogger
    ) {}

    /** @return Collection<int, Budget> */
    public function getUserBudgets(): Collection
    {
        return $this->budgetRepository->getByUserId(Auth::id());
    }

    public function createBudget(array $data): Budget
    {
        $data['user_id'] = Auth::id();

        return $this->budgetRepository->create($data);
    }

    public function getBudget(int $id): ?Budget
    {
        return $this->budgetRepository->findForUser(Auth::id(), $id);
    }

    public function updateBudget(Budget $budget, array $data): bool
    {
        $updated = $this->budgetRepository->update($budget, $data);

        // Limit veya ay değiştiyse eşikler yeni duruma göre yeniden bildirilebilir.
        if ($updated && $budget->wasChanged(['amount', 'month', 'category_id'])) {
            $budget->alerts()->delete();
        }

        return $updated;
    }

    public function deleteBudget(Budget $budget): bool
    {
        return $this->budgetRepository->delete($budget);
    }

    /**
     * Bütçenin harcama durumu. Yan etkisizdir; GET istekleri bunu kullanır.
     * Tutarlar ondalık metindir ("450.00"), hesaplar BCMath ile yapılır.
     */
    public function statusFor(Budget $budget): array
    {
        $spent = $this->budgetRepository->getSpentAmount($budget->user_id, $budget->category_id, $budget->month);
        $limit = (string) $budget->amount;
        $remaining = bcsub($limit, $spent, 2);
        $exceeded = bccomp($remaining, '0', 2) < 0;

        return [
            'status' => $exceeded ? 'exceeded' : 'ok',
            'spent' => $spent,
            'remaining' => $remaining,
            'percent' => $this->percent($spent, $limit),
            'message' => $exceeded ? 'Bütçe limitiniz aşıldı!' : 'Bütçe limitinizde.',
        ];
    }

    /** Kontrolcüler için kimlik ile durum sorgusu. */
    public function checkBudgetStatus(int $budgetId): array
    {
        $budget = $this->getBudget($budgetId);

        return $budget
            ? $this->statusFor($budget)
            : ['status' => 'error', 'message' => 'Bütçe bulunamadı.'];
    }

    /**
     * Bir gider kaydedildikten sonra, aynı kategori ve aydaki bütçe için
     * henüz bildirilmemiş en yüksek eşiği bildirir. Gelirler için bir şey yapmaz.
     * Kullanıcı açıkça verildiği için kuyruk ve komut satırından da çalışır.
     */
    public function checkBudgetsForTransaction(int $userId, Transaction $transaction): void
    {
        if ($transaction->type !== 'expense') {
            return;
        }

        $month = $transaction->date->format('Y-m');

        $budgets = $this->budgetRepository->getByUserId($userId)->filter(
            fn (Budget $b) => $b->category_id === $transaction->category_id && $b->month->format('Y-m') === $month
        );

        foreach ($budgets as $budget) {
            $this->notifyCrossedThreshold($budget);
        }
    }

    private function notifyCrossedThreshold(Budget $budget): void
    {
        $status = $this->statusFor($budget);

        $crossed = array_values(array_filter(
            self::THRESHOLDS,
            fn (int $t) => bccomp($status['percent'], (string) $t, 2) >= 0
        ));

        if ($crossed === []) {
            return;
        }

        $alreadySent = $budget->alerts()->pluck('threshold')->all();
        $pending = array_diff($crossed, $alreadySent);

        if ($pending === []) {
            return;
        }

        // Geçilen tüm eşikler kaydedilir ama yalnızca en yükseği bildirilir:
        // tek işlemle %100'ü aşan kullanıcı ayrıca %80 uyarısı almaz.
        try {
            foreach ($pending as $threshold) {
                BudgetAlert::create(['budget_id' => $budget->id, 'threshold' => $threshold]);
            }
        } catch (UniqueConstraintViolationException) {
            return; // Eşzamanlı bir istek aynı uyarıyı zaten kaydetti.
        }

        $threshold = max($pending);
        $budget->loadMissing('category', 'user');
        $budget->user->notify(new BudgetLimitExceededNotification(
            $budget, $status['spent'], $status['remaining'], $threshold
        ));

        if ($status['status'] === 'exceeded') {
            $this->financialLogger->budgetExceeded(
                $budget->user_id,
                $budget->id,
                (float) $budget->amount,
                (float) $status['spent'],
                (float) $status['percent'],
            );
        }
    }

    private function percent(string $spent, string $limit): string
    {
        return bccomp($limit, '0', 2) > 0
            ? bcdiv(bcmul($spent, '100', 4), $limit, 2)
            : '0.00';
    }
}
