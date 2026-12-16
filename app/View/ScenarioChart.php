<?php

namespace App\View;

use Carbon\CarbonImmutable;

/**
 * Senaryo grafiği: mevcut plan ve senaryonun beklenen çizgileri aynı ölçekte,
 * yanında aylık karşılaştırma tablosu. Koordinatlar tam sayı viewBox birimidir.
 */
final class ScenarioChart
{
    public const WIDTH = 1000;

    public const HEIGHT = 280;

    private const PAD = 8;

    /**
     * @param  non-empty-list<array{date: string, expected_minor: int}>  $plan
     * @param  non-empty-list<array{date: string, expected_minor: int}>  $scenario  Planla aynı günler.
     * @return array{plan: string, scenario: string, zeroY: int, rows: list<array{date: string, plan: int, scenario: int}>}
     */
    public static function build(array $plan, array $scenario, CarbonImmutable $today, int $months): array
    {
        $a = array_column($plan, 'expected_minor');
        $b = array_column($scenario, 'expected_minor');
        // Sıfır her zaman görünsün: ölçek sıfırı içerir.
        $min = min(0, ...$a, ...$b);
        $span = max(1, max(0, ...$a, ...$b) - $min);
        $inner = self::HEIGHT - 2 * self::PAD;
        $steps = max(1, count($a) - 1);
        $y = fn (int $v) => self::PAD + $inner - intdiv(($v - $min) * $inner, $span);
        $line = fn (array $values) => implode(' ', array_map(
            fn (int $i, int $v) => intdiv($i * self::WIDTH, $steps).','.$y($v), array_keys($values), $values,
        ));

        $rows = [];
        for ($m = 0; $m <= $months; $m++) {
            $day = (int) $today->diffInDays($today->addMonthsNoOverflow($m));
            if (isset($a[$day])) {
                $rows[] = ['date' => $plan[$day]['date'], 'plan' => $a[$day], 'scenario' => $b[$day]];
            }
        }

        return ['plan' => $line($a), 'scenario' => $line($b), 'zeroY' => $y(0), 'rows' => $rows];
    }
}
