<?php

namespace App\Http\Resources\Debt;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bir para birimindeki açık kredilerin toplamı.
 *
 * @property array{currency: string, loans: int, monthly: int, interest: int} $resource
 */
class LoanTotalResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $r['currency'],
            /** Kalan anapara. */
            'remaining' => Money::decimal($r['loans'], $r['currency']),
            /** Aylık taksitlerin toplamı. */
            'monthly' => Money::decimal($r['monthly'], $r['currency']),
            /** Kalan taksitlerle ödenecek faiz ve vergi. */
            'remaining_interest' => Money::decimal($r['interest'], $r['currency']),
        ];
    }
}
