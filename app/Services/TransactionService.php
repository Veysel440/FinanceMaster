<?php

namespace App\Services;

use App\Interface\TransactionRepositoryInterface;
use App\Models\Transaction;
use Illuminate\Support\Facades\Auth;

class TransactionService
{
    public function __construct(
        protected TransactionRepositoryInterface $transactionRepository,
        protected BudgetService $budgetService,
        protected FinancialLogger $financialLogger
    ) {}

    public function getUserTransactions(array $filters = [])
    {
        return $this->transactionRepository->getByUserId(Auth::id(), $filters);
    }

    public function createTransaction(array $data): Transaction
    {
        $data['user_id'] = Auth::id();
        $transaction = $this->transactionRepository->create($data);

        $this->financialLogger->transactionCreated(
            $transaction->user_id,
            $transaction->id,
            $transaction->type,
            (float) $transaction->amount,
            $transaction->category_id,
        );

        $this->budgetService->checkBudgetsForTransaction($transaction->user_id, $transaction);

        return $transaction;
    }

    public function getTransaction(int $id): ?Transaction
    {
        return $this->transactionRepository->findForUser(Auth::id(), $id);
    }

    public function updateTransaction(Transaction $transaction, array $data): bool
    {
        $updated = $this->transactionRepository->update($transaction, $data);

        if ($updated) {
            $this->financialLogger->transactionUpdated($transaction->user_id, $transaction->id, $data);
            $this->budgetService->checkBudgetsForTransaction($transaction->user_id, $transaction->refresh());
        }

        return $updated;
    }

    public function deleteTransaction(Transaction $transaction): bool
    {
        $deleted = $this->transactionRepository->delete($transaction);

        if ($deleted) {
            $this->financialLogger->transactionDeleted($transaction->user_id, $transaction->id);
        }

        return $deleted;
    }
}
