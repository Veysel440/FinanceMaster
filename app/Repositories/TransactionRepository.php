<?php

namespace App\Repositories;

use App\Interface\TransactionRepositoryInterface;
use App\Models\Transaction;
use Illuminate\Pagination\LengthAwarePaginator;

class TransactionRepository implements TransactionRepositoryInterface
{
    public function getByUserId(int $userId, array $filters = []): LengthAwarePaginator
    {
        $query = Transaction::with('category', 'account')->where('user_id', $userId);

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        if (! empty($filters['account_id'])) {
            $query->where('account_id', $filters['account_id']);
        }

        return $query->latest('date')->latest('id')->paginate(10);
    }

    public function findForUser(int $userId, int $id): ?Transaction
    {
        return Transaction::with('category', 'account')->where('user_id', $userId)->find($id);
    }
}
