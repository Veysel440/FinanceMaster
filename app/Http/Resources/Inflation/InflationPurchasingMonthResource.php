<?php

namespace App\Http\Resources\Inflation;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bir ayın nominal ve dönem başı fiyatlarıyla (reel) geliri ve gideri.
 *
 * @property array{period: string, income_minor: int, income_real_minor: int, expense_minor: int, expense_real_minor: int, currency: string} $resource
 */
class InflationPurchasingMonthResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $c = $r['currency'];

        return [
            'period' => (string) $r['period'],
            'income' => Money::decimal($r['income_minor'], $c),
            'income_real' => Money::decimal($r['income_real_minor'], $c),
            'expense' => Money::decimal($r['expense_minor'], $c),
            'expense_real' => Money::decimal($r['expense_real_minor'], $c),
        ];
    }
}
