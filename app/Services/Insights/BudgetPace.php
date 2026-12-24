<?php

namespace App\Services\Insights;

use Carbon\CarbonImmutable;

/**
 * Bir bütçenin dönem içindeki gidişi. Dönem takvim ayı ya da maaş gününden
 * maaş gününedir (ADR 0039). Tamamı tam sayı kuruş ve tam sayı yüzde.
 *
 * - Geçmiş ay: sonuç kesindir; tahmin yapılmaz.
 * - Bu ay: doğrusal hız tahmini. Bugüne kadarki harcama, geçen gün sayısına
 *   bölünüp ayın gün sayısıyla çarpılır (önce çarpma, sonra tam sayı bölme;
 *   ara sonuç kuruş × 31'i aşmaz). İleri tarihli yazılmış harcama hıza girmez;
 *   tahmine olduğu gibi bir kez eklenir. Kalan tutar, bugün dahil kalan günlere
 *   bölünerek "günlük pay" bulunur (aşağı yuvarlanır: pay hiçbir zaman
 *   gerçekte kalandan fazla gösterilmez).
 * - Gelecek ay: yalnızca plan.
 */
final class BudgetPace
{
    public const NEAR_PERCENT = 80;

    /**
     * @param  int  $upcoming  $spent içindeki, bugünden sonraya yazılmış pay.
     * @param  CarbonImmutable  $start  Dönemin ilk günü; $end verilmezse o takvim ayı.
     * @return array{
     *     phase: 'past'|'current'|'future', spent: int, upcoming: int, limit: int, remaining: int, percent: int,
     *     state: 'exceeded'|'pace'|'near'|'ok', projected: int|null, dailyLeft: int|null, progress: int|null
     * }
     */
    public static function of(int $spent, int $limit, CarbonImmutable $start, CarbonImmutable $today, ?CarbonImmutable $end = null, int $upcoming = 0): array
    {
        if ($end === null) {
            $start = $start->startOfMonth();
            $end = $start->endOfMonth()->startOfDay();
        }
        $phase = match (true) {
            $end->lt($today->startOfDay()) => 'past',
            $start->gt($today) => 'future',
            default => 'current',
        };

        $projected = $dailyLeft = $progress = null;
        $remaining = $limit - $spent;
        if ($phase === 'current') {
            $days = (int) $start->diffInDays($end) + 1;
            $elapsed = (int) $start->diffInDays($today) + 1;
            $projected = max(0, intdiv(($spent - $upcoming) * $days, $elapsed) + $upcoming);
            $dailyLeft = $remaining > 0 ? intdiv($remaining, $days - $elapsed + 1) : 0;
            $progress = intdiv($elapsed * 100, $days);
        }

        $percent = self::percent($spent, $limit);

        return [
            'phase' => $phase,
            'spent' => $spent,
            'upcoming' => $upcoming,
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

    /** Aşağı yuvarlanır; iadeler gideri geçse de sıfırın altına inmez (ADR 0071). Devreden aşım sınırı tüketmişse (ADR 0041) aşılmış bütçe %100'dür. */
    public static function percent(int $spent, int $limit): int
    {
        return $limit > 0 ? max(0, intdiv($spent * 100, $limit)) : ($spent > $limit ? 100 : 0);
    }
}
