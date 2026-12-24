<?php

namespace App\Services\Planning\Scenarios;

use App\Models\Goal;
use App\Models\Scenario;
use App\Services\Planning\EmergencyFund;
use Carbon\CarbonImmutable;

/**
 * Senaryonun hedeflere ve acil durum fonuna etkisi (ADR 0064). Hiçbir şey yazmaz.
 *
 * - Aylık fark ve aylık kalan tam N aylık penceredendir: son gün pencereye girmez,
 *   yoksa bugün başlayan aylık ödeme N ayda N+1 kez sayılırdı.
 * - Senaryoda ayrılan birikim harcama sayılmaz, aylık kalana geri eklenir.
 * - Fon: bakiye fonun altına inerse eksik fondan karşılanır varsayılır.
 */
final class ScenarioImpact
{
    public function __construct(private EmergencyFund $fund) {}

    /**
     * @return array{monthly_minor: int, saved_minor: int, left: array{before: int, after: int}, goals: array{count: int, needed_minor: int, before: bool, after: bool}|null, fund: array{before_minor: int, after_minor: int, before: array{months: int, days: int}|null, after: array{months: int, days: int}|null}}|null
     */
    public function for(Scenario $scenario, int $months, CarbonImmutable $today): ?array
    {
        if ($scenario->comparison === null) {
            return null;
        }
        $result = $scenario->comparison['result'];
        $forecast = $scenario->comparison['forecast'];
        $saves = $scenario->adjustments->where('kind', ChangeKind::MonthlySave)->modelKeys();
        $savedIn = fn (array $run): int => -array_sum(array_intersect_key($run['effects'], array_flip($saves)));
        $saved = $savedIn($result);

        $points = array_slice($forecast['points'], 0, -1);
        $last = $points[count($points) - 1];
        $window = ScenarioSimulator::run([...$forecast, 'points' => $points, 'items' => array_values(array_filter($forecast['items'], fn (array $i) => $i['date'] <= $last['date']))], $scenario->adjustments, $today);
        $before = $last['expected_minor'] - $forecast['start_minor'];
        $left = ['before' => intdiv($before, $months), 'after' => intdiv($before + $window['diff_minor'] + $savedIn($window), $months)];

        $goals = Goal::active()->where('user_id', $scenario->user_id)->where('currency', $scenario->currency)->where('end_date', '>', $today->toDateString())->get();
        $needed = $goals->sum(fn (Goal $g) => $g->monthlyNeeded($today)->minor);

        $fund = $this->fund->for($scenario->user_id, $scenario->currency, $today);
        $after = $fund['fund_minor'] - $fund['cash_minor'] + min($fund['cash_minor'], max(0, $result['end_minor'])) + $saved;

        return [
            'monthly_minor' => intdiv($window['diff_minor'], $months),
            'saved_minor' => $saved,
            'left' => $left,
            'goals' => $goals->isEmpty() ? null : ['count' => $goals->count(), 'needed_minor' => (int) $needed, 'before' => $left['before'] >= $needed, 'after' => $left['after'] >= $needed],
            'fund' => [
                'before_minor' => $fund['fund_minor'], 'after_minor' => $after,
                'before' => $fund['status'] === 'ok' ? $fund['covered'] : null,
                'after' => $fund['status'] === 'ok' ? EmergencyFund::covered($after, $fund['need_minor']) : null,
            ],
        ];
    }
}
