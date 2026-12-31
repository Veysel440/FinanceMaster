<?php

namespace App\Repositories;

use App\Interface\TransactionRepositoryInterface;
use App\Models\Transaction;
use App\Queries\TransactionFilters;
use Illuminate\Pagination\LengthAwarePaginator;

class TransactionRepository implements TransactionRepositoryInterface
{
    public function getByUserId(int $userId, array $filters = []): LengthAwarePaginator
    {
        $query = TransactionFilters::apply(
            Transaction::with('category', 'account', 'project', 'splits.category', 'fuel')->withReversed()->where('transactions.user_id', $userId),
            $userId,
            $filters,
        );

        return $query->latest('date')->latest('id')->paginate((int) ($filters['per_page'] ?? 10));
    }

    public function findForUser(int $userId, int $id): ?Transaction
    {
        return Transaction::with('category', 'account', 'splits.category', 'fuel')->where('user_id', $userId)->find($id);
    }
}
