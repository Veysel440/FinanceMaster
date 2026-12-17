<?php

namespace App\Repositories;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Interface\ReportRepositoryInterface;
use App\Models\Transaction;
use App\Services\Splits\SplitMoves;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;

class ReportRepository implements ReportRepositoryInterface
{
    public function getSummary(int $userId, string $currency, string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        $query = Transaction::where('user_id', $userId)->where('currency', $currency);

        $this->applyDateFilter($query, $period, $startDate, $endDate);

        $unit = Currency::from($currency);
        $income = Money::ofMinor((int) (clone $query)->where('type', 'income')->sum('amount_minor'), $unit);
        $expense = Money::ofMinor((int) (clone $query)->where('type', 'expense')->sum('amount_minor'), $unit);

        return [
            'income' => $income,
            'expense' => $expense,
            'balance' => $income->minus($expense),
        ];
    }

    public function getCategoryBreakdown(int $userId, string $currency, string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        // categories tablosunda da user_id olduğu için sütunlar tablo adıyla nitelenir.
        $query = Transaction::where('transactions.user_id', $userId)
            ->where('transactions.currency', $currency)
            ->where('transactions.type', 'expense')
            ->join('categories', 'transactions.category_id', '=', 'categories.id')
            ->select('categories.id as category_id', 'categories.name as category_name', DB::raw('SUM(transactions.amount_minor) as total'));

        $this->applyDateFilter($query, $period, $startDate, $endDate, 'transactions.date');

        // Ada göre gruplamak, varsayılan "Market" ile kullanıcının kendi "Market"
        // kategorisini birleştirirdi; kimliğe göre gruplanır.
        $totals = [];
        $moves = SplitMoves::rows($userId, function ($q) use ($currency, $period, $startDate, $endDate) {
            $q->where('transactions.currency', $currency)->where('transactions.type', 'expense');
            $this->applyDateFilter($q, $period, $startDate, $endDate, 'transactions.date');
        });
        foreach ($query->groupBy('categories.id', 'categories.name')->toBase()->get()->concat($moves) as $item) {
            $id = (int) $item->category_id;
            $totals[$id] ??= ['category' => (string) $item->category_name, 'total' => 0];
            $totals[$id]['total'] += (int) $item->total;
        }
        usort($totals, fn ($a, $b) => $b['total'] <=> $a['total']);

        return array_map(fn (array $c) => ['category' => $c['category'], 'total' => self::units($c['total'])], $totals);
    }

    public function getTrendData(int $userId, string $currency, string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        $yearMonth = $this->yearMonthExpression('date');

        $query = Transaction::where('user_id', $userId)
            ->where('currency', $currency)
            ->select(
                DB::raw("{$yearMonth} as period"),
                DB::raw("SUM(CASE WHEN type = 'income' THEN amount_minor ELSE 0 END) as income"),
                DB::raw("SUM(CASE WHEN type = 'expense' THEN amount_minor ELSE 0 END) as expense")
            );

        $this->applyDateFilter($query, $period, $startDate, $endDate);

        $results = $query->groupBy('period')->orderBy('period')->get();

        return [
            'labels' => $results->pluck('period')->toArray(),
            'income' => $results->pluck('income')->map(fn ($v) => self::units($v))->values()->all(),
            'expense' => $results->pluck('expense')->map(fn ($v) => self::units($v))->values()->all(),
        ];
    }

    public function getDailyExpenses(int $userId, string $currency, string $startDate, string $endDate): array
    {
        return Transaction::where('user_id', $userId)
            ->where('currency', $currency)
            ->where('type', 'expense')
            ->whereBetween('date', [$startDate, $endDate])
            ->selectRaw('DATE(date) as day, SUM(amount_minor) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day')
            ->map(fn ($v) => self::units($v))
            ->toArray();
    }

    /**
     * Grafik serileri için alt birimden ana birime (kuruş → lira). Sonuç yalnızca
     * çizim içindir; tutar gösterilen ya da hesaplanan yerlerde Money kullanılır.
     */
    private static function units(int|float|string|null $minor): float
    {
        return ((int) $minor) / 100;
    }

    /**
     * Build a year-month grouping SQL expression for the configured DB driver.
     * Falls back to MySQL-style DATE_FORMAT for unknown drivers.
     */
    private function yearMonthExpression(string $column = 'date'): string
    {
        return match (config('database.default')) {
            'mysql', 'mariadb' => "DATE_FORMAT({$column}, '%Y-%m')",
            'sqlite' => "strftime('%Y-%m', {$column})",
            'pgsql' => "TO_CHAR({$column}, 'YYYY-MM')",
            default => "DATE_FORMAT({$column}, '%Y-%m')",
        };
    }

    protected function applyDateFilter($query, string $period, ?string $startDate, ?string $endDate, string $column = 'date'): void
    {
        if ($startDate && $endDate) {
            $query->whereBetween($column, [$startDate, $endDate]);

            return;
        }

        // Dönemler kullanıcının takvimine göre (ADR 0022). Aralık sorgusu
        // tarih dizinini kullanır; MONTH()/YEAR() sütunu sarıp dizini bozardı.
        $today = BusinessDate::today();
        [$from, $to] = match ($period) {
            'monthly' => [$today->startOfMonth(), $today->endOfMonth()],
            'yearly' => [$today->startOfYear(), $today->endOfYear()],
            'weekly' => [$today->startOfWeek(), $today->endOfWeek()],
            'daily' => [$today, $today],
            default => [null, null],
        };
        if ($from !== null) {
            $query->whereBetween($column, [$from->toDateString(), $to->toDateString()]);
        }
    }
}
