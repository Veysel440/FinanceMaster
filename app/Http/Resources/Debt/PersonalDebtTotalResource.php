<?php

namespace App\Http\Resources\Debt;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bir para birimindeki bitmemiş borç ve alacakların kalanı.
 *
 * @property array{currency: string, borrowed: int, lent: int} $resource
 */
class PersonalDebtTotalResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $r['currency'],
            /** Geri ödeyeceğin. */
            'borrowed' => Money::decimal($r['borrowed'], $r['currency']),
            /** Sana ödenecek. */
            'lent' => Money::decimal($r['lent'], $r['currency']),
        ];
    }
}
