<?php

namespace App\Interface;

use App\Models\Transaction;
use Illuminate\Pagination\LengthAwarePaginator;

interface TransactionRepositoryInterface
{
    public function getByUserId(int $userId, array $filters = []): LengthAwarePaginator;

    /** Yalnızca kullanıcının kendi işlemini döner; başkasınınki için null. */
    public function findForUser(int $userId, int $id): ?Transaction;
}
