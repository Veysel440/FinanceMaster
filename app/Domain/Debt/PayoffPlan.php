<?php

namespace App\Domain\Debt;

/**
 * "Fazladan ödersem?" (ADR 0043): kredileri ay ay yürütür. Her ay taksitler
 * ödenir; fazladan para ve biten kredinin boşa çıkan taksiti sıradaki krediye
 * gider. Sıra: önce en yüksek oran (avalanche) ya da önce en küçük borç (snowball).
 *
 * @phpstan-type Debt array{id: int, balance: int, rate: string, installment: int}
 */
final class PayoffPlan
{
    public const HIGHEST_RATE = 'rate';

    public const SMALLEST = 'small';

    private const SCALE = 20;

    /**
     * @param  list<Debt>  $debts
     * @param  self::HIGHEST_RATE|self::SMALLEST  $order
     * @return array{months: int, paid: int, finished: array<int, int>} Süre, ödenen toplam ve krediye göre bittiği ay.
     */
    public static function run(array $debts, int $monthly, int $once, string $order): array
    {
        usort($debts, fn (array $a, array $b) => $order === self::SMALLEST
            ? [$a['balance'], $a['id']] <=> [$b['balance'], $b['id']]
            : (bccomp($b['rate'], $a['rate'], self::SCALE) ?: $a['id'] <=> $b['id']));

        $owed = array_column(array_map(fn (array $d) => ['id' => $d['id'], 'minor' => (string) $d['balance']], $debts), 'minor', 'id');
        $budget = array_sum(array_column($debts, 'installment')) + $monthly;
        $paid = '0';
        $finished = [];

        // Tek seferlik ödeme bugün yapılır.
        $left = (string) $once;
        foreach ($debts as $d) {
            $left = self::pay($owed, $d['id'], $left, $paid);
        }

        for ($month = 1; $month <= LoanSchedule::MAX_COUNT; $month++) {
            $left = (string) $budget;
            foreach ($debts as $d) {
                $owed[$d['id']] = bcmul($owed[$d['id']], bcadd('1', $d['rate'], self::SCALE), self::SCALE);
            }
            // Önce her kredinin taksiti, sonra artan para sırayla.
            foreach ($debts as $d) {
                $rest = self::pay($owed, $d['id'], (string) $d['installment'], $paid);
                $left = bcsub($left, bcsub((string) $d['installment'], $rest, self::SCALE), self::SCALE);
            }
            foreach ($debts as $d) {
                $left = self::pay($owed, $d['id'], $left, $paid);
            }
            foreach ($debts as $d) {
                // Yarım kuruştan az kalan borç bitmiştir.
                if (! isset($finished[$d['id']]) && bccomp($owed[$d['id']], '0.5', self::SCALE) < 0) {
                    $finished[$d['id']] = $month;
                }
            }
            if (count($finished) === count($debts)) {
                break;
            }
        }

        return ['months' => $finished === [] ? 0 : max($finished), 'paid' => (int) bcadd($paid, '0.5', 0), 'finished' => $finished];
    }

    /**
     * @param  array<int, string>  $owed
     * @return string Artan para.
     */
    private static function pay(array &$owed, int $id, string $money, string &$paid): string
    {
        $part = bccomp($owed[$id], $money, self::SCALE) < 0 ? $owed[$id] : $money;
        $owed[$id] = bcsub($owed[$id], $part, self::SCALE);
        $paid = bcadd($paid, $part, self::SCALE);

        return bcsub($money, $part, self::SCALE);
    }
}
