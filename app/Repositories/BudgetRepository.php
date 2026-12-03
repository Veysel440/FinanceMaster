<?php

namespace App\Repositories;

use App\Interface\BudgetRepositoryInterface;
use App\Models\Budget;
use App\Models\Transaction;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class BudgetRepository implements BudgetRepositoryInterface
{
    /** @return Collection<int, Budget> */
    public function getByUserId(int $userId): Collection
    {
        return Budget::where('user_id', $userId)->with('category')->orderByDesc('month')->get();
    }

    public function create(array $data): Budget
    {
        return Budget::create($data);
    }

    public function findForUser(int $userId, int $id): ?Budget
    {
        return Budget::where('user_id', $userId)->with('category')->find($id);
    }

    public function update(Budget $budget, array $data): bool
    {
        return $budget->update($data);
    }

    public function delete(Budget $budget): bool
    {
        return (bool) $budget->delete();
    }

    public function getSpentMinor(int $userId, int $categoryId, DateTimeInterface|string $month, string $currency): int
    {
        $start = Carbon::parse($month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        // Varsayılan kategoriler tüm kullanıcılarda ortaktır; user_id filtresi
        // olmadan başka kullanıcıların harcamaları da toplanırdı.
        $sum = Transaction::where('user_id', $userId)
            ->where('category_id', $categoryId)
            ->where('type', 'expense')
            ->where('currency', $currency)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->sum('amount_minor');

        return (int) $sum;
    }

    public function existsForMonth(int $userId, int $categoryId, string $month, ?int $ignoreId = null): bool
    {
        return Budget::where('user_id', $userId)
            ->where('category_id', $categoryId)
            ->whereDate('month', Carbon::parse($month)->startOfMonth()->toDateString())
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }
}
