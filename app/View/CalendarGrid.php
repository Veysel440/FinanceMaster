<?php

namespace App\View;

use Carbon\CarbonImmutable;

/**
 * FinancialCalendar::month() sonucunu ay ızgarasına çevirir (Pazartesi ilk).
 *
 * - Hücre: o günün gerçekleşen gelir/gideri (para birimi başına) ve olayları.
 * - Özet (para birimi başına): gerçekleşen gelir/gider ve bugünden sonraki
 *   planlanan gelir/gider. Planlananlar yalnızca düzenli işlem ve taksittir:
 *   kart son ödemesi, karta yazılmış harcamaların ödenmesidir; gider olarak
 *   bir kez daha sayılırsa aynı para iki kez düşer. Hedef son tarihi para
 *   hareketi değildir.
 * - En yoğun hafta: bugünden sonraki planlanan giderin (kullanıcının ana para
 *   biriminde) en büyük olduğu hafta; eşitlikte erken olan.
 */
final class CalendarGrid
{
    /** Planlanan para hareketi sayılan olay türleri. */
    public const MONEY_KINDS = ['recurring', 'installment', 'loan', 'debt', 'circle'];

    /**
     * @param  array{month: string, days: list<array<string, mixed>>, events: list<array<string, mixed>>}  $data
     * @return array{weeks: list<list<array<string, mixed>|null>>, summary: array<string, array{income: int, expense: int, plannedIncome: int, plannedExpense: int}>, busiestWeek: int|null, weekLoads: list<int>}
     */
    public static function build(array $data, CarbonImmutable $today, string $mainCurrency): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $data['month']);
        $todayKey = $today->toDateString();

        $cells = [];
        for ($d = $start; $d->month === $start->month; $d = $d->addDay()) {
            $cells[$d->toDateString()] = ['date' => $d, 'actual' => [], 'events' => [], 'isToday' => $d->toDateString() === $todayKey, 'isPast' => $d->lessThan($today->startOfDay())];
        }

        $summary = [];
        $blank = ['income' => 0, 'expense' => 0, 'plannedIncome' => 0, 'plannedExpense' => 0];
        foreach ($data['days'] as $row) {
            if (! isset($cells[$row['date']])) {
                continue;
            }
            $cells[$row['date']]['actual'][$row['currency']] = ['income' => $row['income_minor'], 'expense' => $row['expense_minor']];
            $summary[$row['currency']] ??= $blank;
            $summary[$row['currency']]['income'] += $row['income_minor'];
            $summary[$row['currency']]['expense'] += $row['expense_minor'];
        }

        // Hafta sırası: ayın ilk gününün haftası 0.
        $lead = $start->dayOfWeekIso - 1;
        $weekOf = fn (string $date) => intdiv($lead + (int) substr($date, 8, 2) - 1, 7);
        $weekLoads = array_fill(0, intdiv($lead + $start->daysInMonth + 6, 7), 0);

        foreach ($data['events'] as $e) {
            if (! isset($cells[$e['date']])) {
                continue;
            }
            $cells[$e['date']]['events'][] = $e;
            $isMoney = in_array($e['kind'], self::MONEY_KINDS, true) && $e['amount_minor'] !== null && $e['date'] >= $todayKey;
            if (! $isMoney) {
                continue;
            }
            $summary[$e['currency']] ??= $blank;
            $key = $e['type'] === 'income' ? 'plannedIncome' : 'plannedExpense';
            $summary[$e['currency']][$key] += $e['amount_minor'];
            if ($key === 'plannedExpense' && $e['currency'] === $mainCurrency) {
                $weekLoads[$weekOf($e['date'])] += $e['amount_minor'];
            }
        }
        ksort($summary);

        $busiest = null;
        foreach ($weekLoads as $i => $load) {
            if ($load > 0 && ($busiest === null || $load > $weekLoads[$busiest])) {
                $busiest = $i;
            }
        }

        $flat = array_merge(array_fill(0, $lead, null), array_values($cells));
        $flat = array_merge($flat, array_fill(0, (7 - count($flat) % 7) % 7, null));

        return ['weeks' => array_chunk($flat, 7), 'summary' => $summary, 'busiestWeek' => $busiest, 'weekLoads' => $weekLoads];
    }
}
