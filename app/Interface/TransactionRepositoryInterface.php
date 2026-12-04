<?php

namespace App\Interface;

use App\Models\Transaction;
use Illuminate\Pagination\LengthAwarePaginator;

interface TransactionRepositoryInterface
{
    public function getByUserId(int $userId, array $filters = []): LengthAwarePaginator;

    public function create(array $data): Transaction;

    /** Yalnızca kullanıcının kendi işlemini döner; başkasınınki için null. */
    public function findForUser(int $userId, int $id): ?Transaction;

    public function update(Transaction $transaction, array $data): bool;

    public function delete(Transaction $transaction): bool;
}
