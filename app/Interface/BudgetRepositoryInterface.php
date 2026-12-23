<?php

namespace App\Interface;

use App\Domain\Budget\BudgetPeriods;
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

    /**
     * Kullanıcının o kategori, dönem ve para birimindeki toplam gideri, alt birim (kuruş) cinsinden.
     *
     * @param  BudgetPeriods|null  $periods  Çağıran dönemleri zaten okuduysa verir; art arda çağrıda yeniden okunmaz.
     */
    public function getSpentMinor(int $userId, int $categoryId, DateTimeInterface|string $month, string $currency, ?BudgetPeriods $periods = null): int;

    /**
     * Bütçelerin her biri için getSpentMinor ile aynı toplam, tek sorguda.
     * Bütçeler aynı kullanıcıya ait olmalıdır.
     *
     * @param  iterable<Budget>  $budgets
     * @return array<int, int> bütçe kimliği => harcanan alt birim
     */
    public function getSpentMinorForBudgets(int $userId, iterable $budgets, ?string $after = null): array;

    public function existsForMonth(int $userId, int $categoryId, string $month, ?int $ignoreId = null): bool;
}
