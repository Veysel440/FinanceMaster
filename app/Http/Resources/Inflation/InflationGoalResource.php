<?php

namespace App\Http\Resources\Inflation;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Hedefin vade tarihindeki enflasyonlu karşılığı.
 *
 * @property array{id: int, title: string, end_date: string, months_left: int, target_minor: int, current_minor: int, inflated_target_minor: int, monthly_minor: int, monthly_inflated_minor: int, currency: string} $resource
 */
class InflationGoalResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $c = $r['currency'];

        return [
            'id' => (int) $r['id'],
            'title' => (string) $r['title'],
            'end_date' => (string) $r['end_date'],
            'months_left' => (int) $r['months_left'],
            'target' => Money::decimal($r['target_minor'], $c),
            'current' => Money::decimal($r['current_minor'], $c),
            /** Bugünkü hedefin vade tarihindeki enflasyonlu karşılığı. */
            'inflated_target' => Money::decimal($r['inflated_target_minor'], $c),
            /** Enflasyonsuz hesapla gereken aylık birikim. */
            'monthly' => Money::decimal($r['monthly_minor'], $c),
            /** Enflasyonlu hedefe göre gereken aylık birikim. */
            'monthly_inflated' => Money::decimal($r['monthly_inflated_minor'], $c),
        ];
    }
}
