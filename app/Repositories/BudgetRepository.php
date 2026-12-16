<?php

namespace App\Repositories;

use App\Interface\BudgetRepositoryInterface;
use App\Models\Budget;
use App\Models\Transaction;
use App\Services\Splits\SplitMoves;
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

        // Bölünmüş işlemler: ayrılan pay eklenir, bu kategoriden ayrılan çıkar.
        $moved = SplitMoves::rows($userId, fn ($q) => $q
            ->where(fn ($w) => $w->where('transactions.category_id', $categoryId)->orWhere('transaction_splits.category_id', $categoryId))
            ->where('transactions.type', 'expense')
            ->where('transactions.currency', $currency)
            ->whereBetween('transactions.date', [$start->toDateString(), $end->toDateString()]))
            ->where('category_id', $categoryId)->sum('total');

        return (int) $sum + (int) $moved;
    }

    public function getSpentMinorForBudgets(int $userId, iterable $budgets): array
    {
        $result = [];
        $categories = [];
        $from = $to = null;
        foreach ($budgets as $budget) {
            $result[$budget->id] = 0;
            $categories[$budget->category_id] = true;
            $start = Carbon::parse($budget->month)->startOfMonth();
            $from = $from === null || $start->lt($from) ? $start : $from;
            $end = $start->copy()->endOfMonth();
            $to = $to === null || $end->gt($to) ? $end : $to;
        }
        if ($result === []) {
            return [];
        }

        // Kategori, para birimi ve ay başına toplam; ay sınırı PHP'de çizilir ki
        // sorgu veritabanına özgü tarih işlevlerine bağlı kalmasın.
        $rows = Transaction::where('user_id', $userId)
            ->whereIn('category_id', array_keys($categories))
            ->where('type', 'expense')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('category_id', 'currency', 'date')
            ->selectRaw('category_id, currency, date, SUM(amount_minor) as total')
            ->toBase()
            ->get()
            ->concat(SplitMoves::rows($userId, fn ($q) => $q
                ->where('transactions.type', 'expense')
                ->whereBetween('transactions.date', [$from->toDateString(), $to->toDateString()])
                ->groupBy('transactions.currency', 'transactions.date')
                ->addSelect('transactions.currency', 'transactions.date')));

        $sums = [];
        foreach ($rows as $row) {
            $key = $row->category_id.'|'.$row->currency.'|'.substr((string) $row->date, 0, 7);
            $sums[$key] = ($sums[$key] ?? 0) + (int) $row->total;
        }

        foreach ($budgets as $budget) {
            $key = $budget->category_id.'|'.$budget->amount->currency->value.'|'.Carbon::parse($budget->month)->format('Y-m');
            $result[$budget->id] = $sums[$key] ?? 0;
        }

        return $result;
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
