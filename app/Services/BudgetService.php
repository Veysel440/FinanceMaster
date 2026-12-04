<?php

namespace App\Services;

use App\Interface\BudgetRepositoryInterface;
use App\Interface\CategoryRepositoryInterface;
use App\Models\Transaction;
use App\Notifications\BudgetLimitExceededNotification;
use App\Services\FinancialLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;

class BudgetService
{
    public function __construct(
        protected BudgetRepositoryInterface $budgetRepository,
        protected CategoryRepositoryInterface $categoryRepository,
        protected FinancialLogger $financialLogger
    ) {}

    public function getUserBudgets()
    {
        return $this->budgetRepository->getByUserId(Auth::id());
    }

    public function createBudget(array $data)
    {
        $data['user_id'] = Auth::id();
        return $this->budgetRepository->create($data);
    }

    public function getBudget(int $id)
    {
        $budget = $this->budgetRepository->findById($id);
        return $budget && $budget->user_id === Auth::id() ? $budget : null;
    }

    public function updateBudget(int $id, array $data): bool
    {
        $budget = $this->getBudget($id);
        return $budget ? $this->budgetRepository->update($id, $data) : false;
    }

    public function deleteBudget(int $id): bool
    {
        $budget = $this->getBudget($id);
        return $budget ? $this->budgetRepository->delete($id) : false;
    }

    /**
     * Bütçenin harcama durumunu hesaplar. Varsayılan olarak yan etkisizdir
     * (GET istekleri bildirim göndermez); bildirim yalnızca $notify true
     * verildiğinde, yani bir gider işlemi kaydedildiğinde gönderilir.
     */
    public function checkBudgetStatus(int $budgetId, bool $notify = false): array
    {
        $budget = $this->getBudget($budgetId);
        if (!$budget) {
            return ['status' => 'error', 'message' => 'Bütçe bulunamadı.'];
        }

        $spent = $this->budgetRepository->getSpentAmount($budget->category_id, $budget->month);
        $remaining = $budget->amount - $spent;

        if ($remaining < 0 && $notify) {
            Auth::user()->notify(new BudgetLimitExceededNotification($budget, $spent, $remaining));

            $this->financialLogger->budgetExceeded(
                $budget->user_id,
                $budget->id,
                (float) $budget->amount,
                (float) $spent,
                $budget->amount > 0 ? round(($spent / $budget->amount) * 100, 1) : 0,
            );
        }

        return [
            'status'    => $remaining >= 0 ? 'ok' : 'exceeded',
            'spent'     => $spent,
            'remaining' => $remaining,
            'message'   => $remaining >= 0 ? 'Bütçe limitinizde.' : 'Bütçe limitiniz aşıldı!',
        ];
    }

    /**
     * After a new transaction is recorded, iterate the user's active budgets
     * and fire over-budget notifications where the spending limit is exceeded.
     * No-op for income-type transactions.
     */
    public function checkBudgetsForTransaction(int $userId, Transaction $transaction): void
    {
        if ($transaction->type !== 'expense') {
            return;
        }

        $budgets = $this->budgetRepository->getByUserId($userId);

        // Yalnızca işlemin kategorisi ve ayına ait bütçe etkilenir.
        $transactionMonth = $transaction->date->format('Y-m');

        foreach ($budgets as $budget) {
            if ($budget->category_id !== $transaction->category_id
                || $budget->month->format('Y-m') !== $transactionMonth) {
                continue;
            }
            $this->checkBudgetStatus($budget->id, notify: true);
        }
    }
}
