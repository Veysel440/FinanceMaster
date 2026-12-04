<?php

namespace App\Http\Resources\Planning;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tahmin dönemindeki planlanan kalem (tekrarlayan kuralın bir tekrarı).
 *
 * @property array{date: string, rule_id: int, title: string, type: string, amount_minor: int, currency: string} $resource
 */
class ForecastItemResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            'date' => (string) $r['date'],
            'rule_id' => (int) $r['rule_id'],
            'title' => (string) $r['title'],
            /** @var 'income'|'expense' */
            'type' => $r['type'],
            'amount' => Money::decimal($r['amount_minor'], $r['currency']),
        ];
    }
}
