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

        if (! empty($filters['q'])) {
            // LIKE joker karakterleri aranan metnin parçası sayılır.
            $term = '%'.addcslashes(trim($filters['q']), '\%_').'%';
            $query->where(fn ($q) => $q
                ->where('description', 'like', $term)
                ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $term)));
        }

        if (! empty($filters['from'])) {
            $query->whereDate('date', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('date', '<=', $filters['to']);
        }

        return $query->latest('date')->latest('id')->paginate(10);
    }

    public function findForUser(int $userId, int $id): ?Transaction
    {
        return Transaction::with('category', 'account')->where('user_id', $userId)->find($id);
    }
}
