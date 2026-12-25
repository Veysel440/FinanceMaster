<?php

namespace App\View;

use Carbon\CarbonImmutable;

/**
 * Senaryo grafiği: mevcut plan ve senaryonun beklenen çizgileri aynı ölçekte,
 * yanında aylık karşılaştırma tablosu.
 */
final class ScenarioChart
{
    /** Değer kutusunda en çok bu kadar gün gezilir; iki yılda her güne kutu yazmak sayfayı şişirir. */
    private const STOPS = 120;

    /**
     * @param  non-empty-list<array{date: string, expected_minor: int}>  $plan
     * @param  non-empty-list<array{date: string, expected_minor: int}>  $scenario  Planla aynı günler.
     * @return array{scale: ChartScale, plan: string, scenario: string, stops: list<array{date: string, x: int, plan: int, scenario: int}>, rows: list<array{date: string, plan: int, scenario: int}>}
     */
    public static function build(array $plan, array $scenario, CarbonImmutable $today, int $months): array
    {
        $a = array_column($plan, 'expected_minor');
        $b = array_column($scenario, 'expected_minor');
        $scale = ChartScale::of(...$a, ...$b);
        $stops = array_map(fn (int $i) => ['date' => $plan[$i]['date'], 'x' => ChartScale::x($i, count($a)), 'plan' => $a[$i], 'scenario' => $b[$i]], ChartScale::marks(count($a), self::STOPS));

        $rows = [];
        for ($m = 0; $m <= $months; $m++) {
            $day = (int) $today->diffInDays($today->addMonthsNoOverflow($m));
            if (isset($a[$day])) {
                $rows[] = ['date' => $plan[$day]['date'], 'plan' => $a[$day], 'scenario' => $b[$day]];
            }
        }

        return ['scale' => $scale, 'plan' => $scale->line($a), 'scenario' => $scale->line($b), 'stops' => $stops, 'rows' => $rows];
    }
}
