<?php

namespace App\Services\Insights;

use Carbon\CarbonImmutable;

/**
 * Hedefin bitiş tahmini: son 3 ayın aylık ortalama katkısıyla kalan tutar
 * kaç ayda kapanır? Tamamen tam sayı.
 *
 *   ay = ⌈kalan / aylık hız⌉  (intdiv(kalan + hız − 1, hız))
 *
 * Tahmini bitiş ayı bu ayın üstüne eklenir ve son tarihin ayıyla ay farkı
 * olarak karşılaştırılır (artı: önce biter, eksi: gecikir). Hız sıfırsa
 * tahmin yoktur; 100 yılı aşan tahmin "çok uzun" sayılır (tarih taşmaz).
 */
final class GoalForecast
{
    public const MAX_MONTHS = 1200;

    /** @return array{state: 'done'|'none'|'too_long'|'ok', months: int|null, finish: CarbonImmutable|null, slack: int|null} */
    public static function of(int $remaining, int $monthlyPace, CarbonImmutable $today, CarbonImmutable $endDate): array
    {
        if ($remaining <= 0) {
            return ['state' => 'done', 'months' => 0, 'finish' => null, 'slack' => null];
        }
        if ($monthlyPace <= 0) {
            return ['state' => 'none', 'months' => null, 'finish' => null, 'slack' => null];
        }

        // Taşmasız tavan bölme: (a + b − 1) büyük a'da taşabilir; kalanla hesaplanır.
        $months = intdiv($remaining, $monthlyPace) + ($remaining % $monthlyPace > 0 ? 1 : 0);
        if ($months > self::MAX_MONTHS) {
            return ['state' => 'too_long', 'months' => $months, 'finish' => null, 'slack' => null];
        }

        $finish = $today->startOfMonth()->addMonths($months);
        $slack = self::monthIndex($endDate) - self::monthIndex($finish);

        return ['state' => 'ok', 'months' => $months, 'finish' => $finish, 'slack' => $slack];
    }

    private static function monthIndex(CarbonImmutable $date): int
    {
        return $date->year * 12 + $date->month - 1;
    }
}
