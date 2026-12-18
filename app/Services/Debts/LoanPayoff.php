<?php

namespace App\Services\Debts;

use App\Domain\Debt\PayoffPlan;
use App\Models\Loan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** "Fazladan ödersem?" (ADR 0043): açık kredilerin bankadaki planı ile fazladan ödemeli hâli. */
final class LoanPayoff
{
    /**
     * @param  Collection<int, Loan>  $loans  Aynı para birimindeki açık krediler.
     * @return array{base: array{ends_on: CarbonImmutable, interest: int}, plans: array<string, array{ends_on: CarbonImmutable, months_saved: int, interest: int, interest_saved: int, loans: list<array{loan: Loan, ends_on: CarbonImmutable}>}>, best: string}
     */
    public function run(Collection $loans, int $monthly, int $once): array
    {
        $debts = [];
        $owed = $total = $months = 0;
        foreach ($loans as $loan) {
            $schedule = $loan->schedule();
            $debts[] = ['id' => $loan->id, 'balance' => $loan->remaining(), 'rate' => $schedule->rate, 'installment' => $loan->installment_minor];
            $left = $loan->installment_count - $loan->paid_count;
            $owed += $loan->remaining();
            $total += $loan->remaining() + $schedule->interestAfter($loan->paid_count);
            $months = max($months, $left);
        }
        // Taksit günleri farklı olabilir; aylar en yakın taksitten sayılır.
        $first = CarbonImmutable::parse((string) $loans->min(fn (Loan $l) => $l->next_due_on?->toDateString()));
        $endsOn = fn (int $month): CarbonImmutable => $first->addMonthsNoOverflow(max(0, $month - 1));

        $plans = [];
        foreach ($loans->count() > 1 ? [PayoffPlan::HIGHEST_RATE, PayoffPlan::SMALLEST] : [PayoffPlan::HIGHEST_RATE] as $order) {
            $run = PayoffPlan::run($debts, $monthly, $once, $order);
            asort($run['finished']);
            $plans[$order] = [
                'ends_on' => $endsOn($run['months']),
                'months_saved' => max(0, $months - $run['months']),
                'interest' => max(0, $run['paid'] - $owed),
                'interest_saved' => max(0, $total - $run['paid']),
                'loans' => array_map(fn (int $id, int $month) => ['loan' => $loans->firstWhere('id', $id), 'ends_on' => $endsOn($month)], array_keys($run['finished']), $run['finished']),
            ];
        }

        return [
            'base' => ['ends_on' => $endsOn($months), 'interest' => $total - $owed],
            'plans' => $plans,
            'best' => ($plans[PayoffPlan::SMALLEST]['interest'] ?? PHP_INT_MAX) < $plans[PayoffPlan::HIGHEST_RATE]['interest'] ? PayoffPlan::SMALLEST : PayoffPlan::HIGHEST_RATE,
        ];
    }
}
