<?php

namespace App\Http\Resources\Planning;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bir günün gerçekleşen gelir ve gider toplamı.
 *
 * @property array{date: string, currency: string, income_minor: int, expense_minor: int} $resource
 */
class CalendarDayResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            'date' => (string) $r['date'],
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $r['currency'],
            'income' => Money::decimal($r['income_minor'], $r['currency']),
            'expense' => Money::decimal($r['expense_minor'], $r['currency']),
        ];
    }
}
