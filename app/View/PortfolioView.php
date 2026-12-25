<?php

namespace App\View;

use App\Domain\Money\IntegerMath;
use App\Services\Portfolio\Asset;

/** Portföy sayfasının toplamları, sıralı listesi ve grafiği. Tutarlar TL kuruşudur. */
final class PortfolioView
{
    public const WIDTH = 1000;

    public const HEIGHT = 240;

    private const PAD = 8;

    /**
     * @param  list<Asset>  $assets
     * @param  non-empty-list<string>  $days
     * @return array{held: list<array{asset: Asset, share: int, gain: int, points: int|null}>, value: int, cost: int, gain: int, points: int|null, realised: int, exact: bool, exactStocks: bool, days: list<string>, values: list<int>, costs: list<int>, chart: array{value: string, cost: string}}
     */
    public static function build(array $assets, array $days): array
    {
        $values = $costs = array_fill(0, count($days), 0);
        $held = [];
        $realised = 0;
        $exact = $exactStocks = true;
        foreach ($assets as $asset) {
            foreach ($asset->values as $k => $value) {
                $values[$k] += $value;
                $costs[$k] += $asset->costs[$k];
            }
            $realised += $asset->gain();
            if ($asset->stockId === null) {
                $exact = $exact && $asset->exact;
            } else {
                $exactStocks = $exactStocks && $asset->exact;
            }
        }
        $value = end($values);
        $cost = end($costs);

        foreach ($assets as $asset) {
            if ($asset->quantity() > 0) {
                $gain = $asset->value() - $asset->cost();
                $held[] = ['asset' => $asset, 'share' => self::ratio($asset->value(), $value) ?? 0, 'gain' => $gain, 'points' => self::ratio($gain, $asset->cost())];
            }
        }
        usort($held, fn (array $a, array $b) => $b['asset']->value() <=> $a['asset']->value());

        // İlk kayda kadar olan boş aylar çizilmez.
        $start = 0;
        while ($start < count($days) - 1 && $costs[$start] === 0 && $values[$start] === 0) {
            $start++;
        }
        $values = array_slice($values, $start);
        $costs = array_slice($costs, $start);

        return [
            'held' => $held, 'value' => $value, 'cost' => $cost, 'gain' => $value - $cost, 'points' => self::ratio($value - $cost, $cost),
            'realised' => $realised, 'exact' => $exact, 'exactStocks' => $exactStocks, 'days' => array_slice($days, $start), 'values' => $values, 'costs' => $costs,
            'chart' => self::chart($values, $costs),
        ];
    }

    /** Parçanın bütüne oranı, binde bir; bütün sıfırsa null. */
    public static function ratio(int $part, int $whole): ?int
    {
        if ($whole <= 0) {
            return null;
        }
        $points = IntegerMath::mulDiv(abs($part), 1000, $whole);

        return $part < 0 ? -$points : $points;
    }

    /**
     * Değer ve maliyet çizgileri; koordinatlar tam sayı viewBox birimidir.
     *
     * @param  list<int>  $values
     * @param  list<int>  $costs
     * @return array{value: string, cost: string}
     */
    private static function chart(array $values, array $costs): array
    {
        $top = max(1, ...$values, ...$costs);
        $steps = max(1, count($values) - 1);
        $line = function (array $points) use ($top, $steps): string {
            $xy = [];
            foreach ($points as $i => $v) {
                $xy[] = intdiv($i * self::WIDTH, $steps).','.(self::HEIGHT - self::PAD - IntegerMath::mulDiv($v, self::HEIGHT - 2 * self::PAD, $top));
            }

            return implode(' ', $xy);
        };

        return ['value' => $line($values), 'cost' => $line($costs)];
    }
}
