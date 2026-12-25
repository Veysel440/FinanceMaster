<?php

namespace App\View;

use App\Domain\Money\CurrencyConverter;
use App\Services\NetWorth\Position;

/**
 * Net varlık grafiği: her ölçüm için sıfırın üstünde varlık, altında borç
 * çubuğu ve net değer çizgisi.
 */
final class NetWorthChart
{
    /**
     * @param  non-empty-list<array{assets: int, debts: int, net: int, empty: bool}>  $points
     * @return array{scale: ChartScale, net: string}
     */
    public static function build(array $points): array
    {
        $scale = ChartScale::of(...array_column($points, 'assets'), ...array_map(fn (array $p) => -$p['debts'], $points));
        $line = [];
        foreach ($points as $i => $p) {
            $line[] = ChartScale::center($i, count($points)).','.$scale->y($p['net']);
        }
        // Tek ölçümde çizgi yuvarlak uçlu bir nokta olarak görünür.
        if (count($line) === 1) {
            $line[] = $line[0];
        }

        return ['scale' => $scale, 'net' => implode(' ', $line)];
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
