<?php

namespace App\Interface;

use App\Models\Budget;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;

interface BudgetRepositoryInterface
{
    /** @return Collection<int, Budget> */
    public function getByUserId(int $userId): Collection;

    public function create(array $data): Budget;

    /** Yalnızca kullanıcının kendi bütçesini döner; başkasınınki için null. */
    public function findForUser(int $userId, int $id): ?Budget;

    public function update(Budget $budget, array $data): bool;

    public function delete(Budget $budget): bool;

    /** Kullanıcının o kategori ve aydaki toplam gideri (ondalık metin, ör. "450.00"). */
    public function getSpentAmount(int $userId, int $categoryId, DateTimeInterface|string $month): string;

    public function existsForMonth(int $userId, int $categoryId, string $month, ?int $ignoreId = null): bool;
}
