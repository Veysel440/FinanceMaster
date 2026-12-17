<?php

namespace App\Services\Budget;

use App\Domain\Budget\BudgetPeriod;
use App\Models\Transaction;

/** Bir dönemin gelir ve gider toplamı; kuruş, tek sorgu. Transferler sayılmaz. */
final class PeriodTotals
{
    /** @return array{income: int, expense: int, net: int} */
    public function for(int $userId, string $currency, BudgetPeriod $period): array
    {
        $totals = Transaction::where('user_id', $userId)
            ->where('currency', $currency)
            ->whereBetween('date', [$period->start->toDateString(), $period->end->toDateString()])
            ->groupBy('type')
            ->selectRaw('type, SUM(amount_minor) as total')
            ->toBase()
            ->pluck('total', 'type');
        $income = (int) ($totals['income'] ?? 0);
        $expense = (int) ($totals['expense'] ?? 0);

        return ['income' => $income, 'expense' => $expense, 'net' => $income - $expense];
    }
}
