<?php

namespace App\View;

use App\Domain\Money\CurrencyConverter;
use App\Services\NetWorth\Position;

/**
 * Net varlık grafiği: her ölçüm için sıfırın üstünde varlık, altında borç
 * çubuğu ve net değer çizgisi. Koordinatlar tam sayı viewBox birimidir.
 */
final class NetWorthChart
{
    public const WIDTH = 1000;

    public const HEIGHT = 280;

    private const PAD = 8;

    private const MAX_BAR = 48;

    /**
     * @param  non-empty-list<array{assets: int, debts: int, net: int, empty: bool}>  $points
     * @return array{zeroY: int, barWidth: int, bars: list<array{x: int, assetsY: int, assetsH: int, debtsH: int}>, net: string}
     */
    public static function build(array $points): array
    {
        $top = max(1, ...array_column($points, 'assets'));
        $bottom = max(0, ...array_column($points, 'debts'));
        $inner = self::HEIGHT - 2 * self::PAD;
        $height = fn (int $v): int => intdiv($v * $inner, $top + $bottom);
        $zeroY = self::PAD + $height($top);
        $slot = intdiv(self::WIDTH, count($points));
        $width = min(self::MAX_BAR, intdiv($slot * 3, 5));

        $bars = [];
        $line = [];
        foreach ($points as $i => $p) {
            $center = $i * $slot + intdiv($slot, 2);
            $h = $height($p['assets']);
            $bars[] = ['x' => $center - intdiv($width, 2), 'assetsY' => $zeroY - $h, 'assetsH' => $h, 'debtsH' => $height($p['debts'])];
            $line[] = $center.','.($zeroY - $height($p['net']));
        }
        // Tek ölçümde çizgi yuvarlak uçlu bir nokta olarak görünür.
        if (count($line) === 1) {
            $line[] = $line[0];
        }

        return ['zeroY' => $zeroY, 'barWidth' => $width, 'bars' => $bars, 'net' => implode(' ', $line)];
    }

    /**
     * Bugünkü kalemler; büyükten küçüğe, kuru bilinmeyenler sonda.
     *
     * @param  list<Position>  $positions
     * @return array{assets: list<array{position: Position, value: int|null}>, debts: list<array{position: Position, value: int|null}>}
     */
    public static function groups(array $positions, CurrencyConverter $converter, string $currency): array
    {
        $groups = ['assets' => [], 'debts' => []];
        foreach ($positions as $p) {
            $value = $converter->convert(abs((int) $p->current()), $p->currency, $currency);
            $groups[$p->isDebt() ? 'debts' : 'assets'][] = ['position' => $p, 'value' => $value];
        }
        foreach ($groups as &$rows) {
            usort($rows, fn (array $a, array $b) => ($b['value'] ?? -1) <=> ($a['value'] ?? -1));
        }

        return $groups;
    }
}
