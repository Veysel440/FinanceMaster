<?php

namespace App\Services\Insights;

use Carbon\CarbonImmutable;

/**
 * Bir bütçenin ay içindeki gidişi. Tamamı tam sayı kuruş ve tam sayı yüzde.
 *
 * - Geçmiş ay: sonuç kesindir; tahmin yapılmaz.
 * - Bu ay: doğrusal hız tahmini. Bugüne kadarki harcama, geçen gün sayısına
 *   bölünüp ayın gün sayısıyla çarpılır (önce çarpma, sonra tam sayı bölme;
 *   ara sonuç kuruş × 31'i aşmaz). Kalan tutar, bugün dahil kalan günlere
 *   bölünerek "günlük pay" bulunur (aşağı yuvarlanır: pay hiçbir zaman
 *   gerçekte kalandan fazla gösterilmez).
 * - Gelecek ay: yalnızca plan.
 */
final class BudgetPace
{
    public const NEAR_PERCENT = 80;

    /**
     * @return array{
     *     phase: 'past'|'current'|'future', spent: int, limit: int, remaining: int, percent: int,
     *     state: 'exceeded'|'pace'|'near'|'ok', projected: int|null, dailyLeft: int|null, progress: int|null
     * }
     */
    public static function of(int $spent, int $limit, CarbonImmutable $month, CarbonImmutable $today): array
    {
        $month = $month->startOfMonth();
        $phase = match (true) {
            $month->lt($today->startOfMonth()) => 'past',
            $month->gt($today->startOfMonth()) => 'future',
            default => 'current',
        };

        $projected = $dailyLeft = $progress = null;
        $remaining = $limit - $spent;
        if ($phase === 'current') {
            $days = $today->daysInMonth;
            $elapsed = $today->day;
            $projected = intdiv($spent * $days, $elapsed);
            $dailyLeft = $remaining > 0 ? intdiv($remaining, $days - $elapsed + 1) : 0;
            $progress = intdiv($elapsed * 100, $days);
        }

        $percent = $limit > 0 ? intdiv($spent * 100, $limit) : 0;

        return [
            'phase' => $phase,
            'spent' => $spent,
            'limit' => $limit,
            'remaining' => $remaining,
            'percent' => $percent,
            'state' => match (true) {
                $spent > $limit => 'exceeded',
                $projected !== null && $projected > $limit => 'pace',
                $percent >= self::NEAR_PERCENT => 'near',
                default => 'ok',
            },
            'projected' => $projected,
            'dailyLeft' => $dailyLeft,
            'progress' => $progress,
        ];
    }
}
