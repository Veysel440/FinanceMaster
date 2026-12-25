<?php

namespace App\View;

/**
 * Nakit akışı tahmininin grafiği ve türetilen iki sayı. Para tutarları hep
 * tam sayı (kuruş); konumlar ChartScale'in tam sayı birimidir.
 *
 * - Güvenli harcama payı: bugün yapılacak ek bir harcama bütün tahmin
 *   noktalarını aynı tutarda düşürür. Kötümser çizginin en düşük noktası,
 *   bakiye hiç eksiye düşmeden bugün harcanabilecek en büyük tutardır:
 *   max(0, min(low)). Kötümser çizgi zaten eksiye iniyorsa pay 0'dır.
 *   Dönemden sonraya kalan kart borcu da paydan ayrılır: o para harcanmıştır.
 * - İlk eksi gün: beklenen çizginin ilk kez sıfırın altına indiği gün.
 */
final class ForecastChart
{
    /**
     * @param  list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>  $points
     * @return array{scale: ChartScale, expected: string, band: string, safe: int, firstNegative: string|null, weekly: list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>, x: array<string, int>}
     */
    public static function build(array $points, int $cardDebtAfter = 0): array
    {
        if ($points === []) {
            return ['scale' => ChartScale::of(), 'expected' => '', 'band' => '', 'safe' => 0, 'firstNegative' => null, 'weekly' => [], 'x' => []];
        }

        $lows = array_column($points, 'low_minor');
        $highs = array_column($points, 'high_minor');
        $scale = ChartScale::of(...$lows, ...$highs);
        $n = count($points);

        $xs = [];
        $firstNegative = null;
        foreach ($points as $i => $p) {
            $xs[$p['date']] = ChartScale::x($i, $n);
            if ($firstNegative === null && $p['expected_minor'] < 0) {
                $firstNegative = $p['date'];
            }
        }

        $weekly = [];
        foreach ($points as $i => $p) {
            if ($i % 7 === 0 || $i === $n - 1) {
                $weekly[] = $p;
            }
        }

        return [
            'scale' => $scale,
            'expected' => $scale->line(array_column($points, 'expected_minor')),
            'band' => $scale->line($highs).' '.implode(' ', array_reverse(explode(' ', $scale->line($lows)))),
            'safe' => max(0, min(min($lows), $points[$n - 1]['low_minor'] - $cardDebtAfter)),
            'firstNegative' => $firstNegative,
            'weekly' => $weekly,
            'x' => $xs,
        ];
    }
}
