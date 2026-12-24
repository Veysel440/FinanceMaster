<?php

namespace App\View;

/**
 * Nakit akışı tahmininin grafiği ve türetilen iki sayı. Para tutarları hep
 * tam sayı (kuruş); SVG koordinatları da tam sayı viewBox birimidir.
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
    public const WIDTH = 1000;

    public const HEIGHT = 280;

    private const PAD = 8;

    /**
     * @param  list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>  $points
     * @return array{expected: string, band: string, zeroY: int|null, safe: int, firstNegative: string|null, weekly: list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>, x: array<string, int>}
     */
    public static function build(array $points, int $cardDebtAfter = 0): array
    {
        if ($points === []) {
            return ['expected' => '', 'band' => '', 'zeroY' => null, 'safe' => 0, 'firstNegative' => null, 'weekly' => [], 'x' => []];
        }

        $lowest = min(array_column($points, 'low_minor'));
        $highest = max(array_column($points, 'high_minor'));
        // Sıfır her zaman görünsün: ölçek sıfırı içerir.
        $min = min(0, $lowest);
        $max = max(0, $highest);
        $span = max(1, $max - $min);
        $n = count($points);
        $inner = self::HEIGHT - 2 * self::PAD;

        $x = fn (int $i) => $n === 1 ? 0 : intdiv($i * self::WIDTH, $n - 1);
        // Büyük kuruş değerlerinde taşmasın diye önce ölçek küçültülür: (v−min)·inner ≤ ~10^13·272.
        $y = fn (int $v) => self::PAD + $inner - intdiv(($v - $min) * $inner, $span);

        $expected = [];
        $upper = [];
        $lower = [];
        $xs = [];
        $firstNegative = null;
        foreach ($points as $i => $p) {
            $xs[$p['date']] = $x($i);
            $expected[] = $x($i).','.$y($p['expected_minor']);
            $upper[] = $x($i).','.$y($p['high_minor']);
            $lower[] = $x($i).','.$y($p['low_minor']);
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
            'expected' => implode(' ', $expected),
            'band' => implode(' ', [...$upper, ...array_reverse($lower)]),
            'zeroY' => $y(0),
            'safe' => max(0, min($lowest, $points[$n - 1]['low_minor'] - $cardDebtAfter)),
            'firstNegative' => $firstNegative,
            'weekly' => $weekly,
            'x' => $xs,
        ];
    }
}
