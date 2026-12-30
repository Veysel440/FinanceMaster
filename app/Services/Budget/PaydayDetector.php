<?php

namespace App\Services\Budget;

use App\Domain\Budget\BudgetPeriods;
use App\Models\Transaction;
use Carbon\CarbonImmutable;

/**
 * Gelir kayıtlarından maaş gününü bulur (ADR 0039). Yalnızca önerir; ayar
 * kendiliğinden değişmez.
 *
 * Algoritma: son sekiz ayın gelirleri kategorilere ayrılır. Her kategoride
 * ana ödemeler alınır (en büyüğünün en az yarısı; küçük iade ve ek ödemeler
 * elenir). Görülen günlerden türeyen her (gün, kaydırma) kuralı denenir ve
 * kuralın ürettiği başlangıçlarla birebir aynı güne düşen ödemeler sayılır.
 *
 * Öneri için en az üç ödeme, ödemelerin en az dörtte üçünün kurala uyması ve
 * son ödemenin de uyması gerekir: iş değiştirenin eski günü önerilmez, her
 * gün gelir yazan esnafa maaş günü uydurulmaz. Eşitlikte en yalın kural
 * (kaydırmasız, sonra küçük gün) kazanır.
 */
final class PaydayDetector
{
    private const MONTHS = 8;

    private const MIN_PAYMENTS = 3;

    /** Bundan çok ana ödemesi olan kategori maaş değildir. */
    private const MAX_PAYMENTS = 12;

    /**
     * Bütçe dönemi önerisi: takvim ayıyla aynı kural önerilmez.
     *
     * @return array{day: int, shift: string, payments: int}|null
     */
    public function suggest(int $userId, string $currency, CarbonImmutable $today): ?array
    {
        $rule = $this->detect($userId, $currency, $today);

        return $rule !== null && ($rule['day'] !== 1 || $rule['shift'] !== 'none') ? $rule : null;
    }

    /** @return array{day: int, shift: string, payments: int}|null */
    public function detect(int $userId, string $currency, CarbonImmutable $today): ?array
    {
        $rows = Transaction::where('user_id', $userId)
            ->where('currency', $currency)
            ->where('type', 'income')
            ->whereBetween('date', [$today->startOfMonth()->subMonths(self::MONTHS)->toDateString(), $today->toDateString()])
            ->groupBy('category_id', 'date')
            ->selectRaw('category_id, date, SUM(amount_minor) as total')
            ->toBase()
            ->get();

        $byCategory = [];
        foreach ($rows as $row) {
            $byCategory[(int) $row->category_id][substr((string) $row->date, 0, 10)] = (int) $row->total;
        }
        // Maaş, gelirin en büyük kalemidir.
        uasort($byCategory, fn (array $a, array $b) => array_sum($b) <=> array_sum($a));

        foreach ($byCategory as $payments) {
            $largest = max($payments);
            $dates = array_keys(array_filter($payments, fn (int $minor) => $minor * 2 >= $largest));
            if (count($dates) < self::MIN_PAYMENTS || count($dates) > self::MAX_PAYMENTS) {
                continue;
            }
            if ($rule = self::fit($dates)) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $dates  "Y-m-d"
     * @return array{day: int, shift: string, payments: int}|null
     */
    public static function fit(array $dates): ?array
    {
        if ($dates === []) {
            return null;
        }
        sort($dates);
        $last = $dates[count($dates) - 1];

        $best = null;
        foreach (BudgetPeriods::SHIFTS as $shift) {
            foreach (self::candidateDays($dates) as $day) {
                $periods = new BudgetPeriods($day, $shift);
                $hits = count(array_filter($dates, fn (string $d) => $periods->startOf($periods->monthOf($d)) === $d));
                if ($hits < self::MIN_PAYMENTS || $hits * 4 < count($dates) * 3 || $periods->startOf($periods->monthOf($last)) !== $last) {
                    continue;
                }
                if ($best === null || $hits > $best['payments']) {
                    $best = ['day' => $day, 'shift' => $shift, 'payments' => $hits];
                }
            }
        }

        return $best;
    }

    /**
     * Görülen günler; biri ayın son günüyse 29–31 de denenir. Kaydırılmış
     * ödeme tek başına bakılmaz: kuralın kendi günü de en az bir ayda görülür.
     *
     * @param  list<string>  $dates
     * @return list<int>
     */
    private static function candidateDays(array $dates): array
    {
        $days = [];
        foreach ($dates as $date) {
            $day = (int) substr($date, 8, 2);
            $days[$day] = $day;
            if ($day >= 28) {
                $days += [29 => 29, 30 => 30, 31 => 31];
            }
        }
        sort($days);

        return $days;
    }
}
