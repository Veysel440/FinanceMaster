<?php

namespace App\Http\Resources\Scenario;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Senaryonun hedeflere ve acil durum fonuna etkisi (ADR 0064).
 *
 * @property array<string, mixed> $resource
 */
class ScenarioImpactResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $money = fn (int $minor): string => Money::decimal($minor, $r['currency']);

        return [
            /** Aylık ortalama fark (senaryo − plan). */
            'monthly_difference' => $money($r['monthly_minor']),
            /** Senaryoda ayrılan birikimin toplamı. */
            'saved' => $money($r['saved_minor']),
            'monthly_left_before' => $money($r['left']['before']),
            'monthly_left_after' => $money($r['left']['after']),
            /** @var array{count: int, monthly_needed: string, enough_before: bool, enough_after: bool}|null Etkin hedefler; yoksa null. */
            'goals' => $r['goals'] === null ? null : ['count' => $r['goals']['count'], 'monthly_needed' => $money($r['goals']['needed_minor']), 'enough_before' => $r['goals']['before'], 'enough_after' => $r['goals']['after']],
            /** @var array{before: string, after: string, months_before: int|null, months_after: int|null} Acil durum fonu; zorunlu gider bilinmiyorsa ay sayısı null. */
            'emergency_fund' => ['before' => $money($r['fund']['before_minor']), 'after' => $money($r['fund']['after_minor']), 'months_before' => $r['fund']['before']['months'] ?? null, 'months_after' => $r['fund']['after']['months'] ?? null],
        ];
    }
}
