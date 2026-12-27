<?php

namespace App\Services;

use App\Interface\TransactionRepositoryInterface;
use App\Models\Transaction;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

/**
 * İşlem okumaları. Yazmalar (oluştur/güncelle/sil) App\Actions\Transactions
 * altındadır: her biri tek veritabanı işlemi içinde denetim kaydı ve bütçe
 * uyarısıyla birlikte çalışır.
 */
class TransactionService
{
    public function __construct(
        protected TransactionRepositoryInterface $transactionRepository,
    ) {}

    /** @param  array{type?: string, category_id?: int|string, account_id?: int|string, project_id?: int|string, q?: string, from?: string, to?: string, per_page?: int|string}  $filters */
    public function getUserTransactions(array $filters = []): LengthAwarePaginator
    {
        return $this->transactionRepository->getByUserId(Auth::id(), $filters);
    }

    public function getTransaction(int $id): ?Transaction
    {
        return $this->transactionRepository->findForUser(Auth::id(), $id);
    }
}
