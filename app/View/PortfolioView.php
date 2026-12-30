<?php

namespace App\View;

use App\Domain\Money\IntegerMath;
use App\Services\Portfolio\Asset;
use Carbon\CarbonImmutable;

/** Portföy sayfasının toplamları, sıralı listesi ve grafiği. Tutarlar TL kuruşudur. */
final class PortfolioView
{
    /** Grafiğin uzunluğu: 12 ay sonu ve bugün. */
    private const MONTHS = 12;

    /** @return non-empty-list<CarbonImmutable> Artan sırada; sonuncusu bugün. */
    public static function dates(CarbonImmutable $today): array
    {
        $dates = [];
        for ($i = self::MONTHS - 1; $i >= 0; $i--) {
            $dates[] = $today->startOfMonth()->subMonthsNoOverflow($i)->subDay();
        }

        return [...$dates, $today];
    }

    /**
     * @param  list<Asset>  $assets
     * @param  non-empty-list<string>  $days
     * @return array{held: list<array{asset: Asset, share: int, gain: int, points: int|null}>, value: int, cost: int, gain: int, points: int|null, realised: int, exact: bool, days: list<string>, values: list<int>, costs: list<int>, scale: ChartScale}
     */
    public static function build(array $assets, array $days): array
    {
        $values = $costs = array_fill(0, count($days), 0);
        $held = [];
        $realised = 0;
        $exact = true;
        foreach ($assets as $asset) {
            foreach ($asset->values as $k => $value) {
                $values[$k] += $value;
                $costs[$k] += $asset->costs[$k];
            }
            $realised += $asset->gain();
            $exact = $exact && $asset->exact;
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
            'realised' => $realised, 'exact' => $exact, 'days' => array_slice($days, $start), 'values' => $values, 'costs' => $costs,
            'scale' => ChartScale::of(...$values, ...$costs),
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
}
