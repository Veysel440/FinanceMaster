<?php

namespace App\Repositories;

use App\Domain\Budget\BudgetPeriods;
use App\Interface\BudgetRepositoryInterface;
use App\Models\Budget;
use App\Models\Transaction;
use App\Services\Budget\BudgetCalendar;
use App\Services\Splits\SplitMoves;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class BudgetRepository implements BudgetRepositoryInterface
{
    public function __construct(private BudgetCalendar $calendar) {}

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

    public function getSpentMinor(int $userId, int $categoryId, DateTimeInterface|string $month, string $currency, ?BudgetPeriods $periods = null): int
    {
        $period = ($periods ?? $this->calendar->for($userId))->of(Carbon::parse($month)->format('Y-m'));
        $range = [$period->start->toDateString(), $period->end->toDateString()];

        // Varsayılan kategoriler tüm kullanıcılarda ortaktır; user_id filtresi
        // olmadan başka kullanıcıların harcamaları da toplanırdı.
        $sum = Transaction::where('user_id', $userId)
            ->where('category_id', $categoryId)
            ->where('type', 'expense')
            ->where('currency', $currency)
            ->whereBetween('date', $range)
            ->sum('amount_minor');

        // Bölünmüş işlemler: ayrılan pay eklenir, bu kategoriden ayrılan çıkar.
        $moved = SplitMoves::rows($userId, fn ($q) => $q
            ->where(fn ($w) => $w->where('transactions.category_id', $categoryId)->orWhere('transaction_splits.category_id', $categoryId))
            ->where('transactions.type', 'expense')
            ->where('transactions.currency', $currency)
            ->whereBetween('transactions.date', $range))
            ->where('category_id', $categoryId)->sum('total');

        return (int) $sum + (int) $moved;
    }

    public function getSpentMinorForBudgets(int $userId, iterable $budgets, ?string $after = null): array
    {
        if ($after !== null || ! SharedReads::active()) {
            return $this->sumSpent($userId, $budgets, $after);
        }
        // Ortak okumada son dönemlerin bütün bütçeleri bir kez toplanır; daha eskisi ayrıca.
        $known = SharedReads::get('spent:'.$userId, fn () => $this->sumSpent($userId, Budget::recentOf($userId), null));
        $budgets = collect($budgets);
        $known += $this->sumSpent($userId, $budgets->reject(fn (Budget $b) => isset($known[$b->id])), null);

        return array_intersect_key($known, array_flip($budgets->pluck('id')->all()));
    }

    /**
     * @param  iterable<Budget>  $budgets
     * @return array<int, int>
     */
    private function sumSpent(int $userId, iterable $budgets, ?string $after): array
    {
        $result = [];
        $categories = $currencies = [];
        $from = $to = null;
        foreach ($budgets as $budget) {
            $result[$budget->id] = 0;
            $categories[$budget->category_id] = true;
            $currencies[$budget->amount->currency->value] = true;
            $month = $budget->period();
            $from = $from === null || $month < $from ? $month : $from;
            $to = $to === null || $month > $to ? $month : $to;
        }
        if ($result === []) {
            return [];
        }
        $periods = $this->calendar->for($userId);
        $range = [$periods->of($from)->start->toDateString(), $periods->of($to)->end->toDateString()];

        if ($after !== null) {
            $range[0] = max($range[0], CarbonImmutable::parse($after)->addDay()->toDateString());
        }

        // Kategori, para birimi ve dönem başına toplam; dönem sınırı PHP'de çizilir ki
        // sorgu veritabanına özgü tarih işlevlerine bağlı kalmasın. Para birimi süzgeci
        // dizinin (user_id, currency, date …) tarih aralığına inmesini sağlar.
        $rows = Transaction::where('user_id', $userId)
            ->whereIn('currency', array_keys($currencies))
            ->whereIn('category_id', array_keys($categories))
            ->where('type', 'expense')
            ->whereBetween('date', $range)
            ->groupBy('category_id', 'currency', 'date')
            ->selectRaw('category_id, currency, date, SUM(amount_minor) as total')
            ->toBase()
            ->get()
            ->concat(SplitMoves::rows($userId, fn ($q) => $q
                ->where('transactions.type', 'expense')
                ->whereIn('transactions.currency', array_keys($currencies))
                ->whereBetween('transactions.date', $range)
                ->groupBy('transactions.currency', 'transactions.date')
                ->addSelect('transactions.currency', 'transactions.date')));

        $sums = [];
        $monthOf = [];
        foreach ($rows as $row) {
            $month = $monthOf[(string) $row->date] ??= $periods->monthOf((string) $row->date);
            $key = $row->category_id.'|'.$row->currency.'|'.$month;
            $sums[$key] = ($sums[$key] ?? 0) + (int) $row->total;
        }

        foreach ($budgets as $budget) {
            $key = $budget->category_id.'|'.$budget->amount->currency->value.'|'.$budget->period();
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
