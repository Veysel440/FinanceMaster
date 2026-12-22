<?php

namespace App\Http\Resources\NetWorth;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kalemin bir günkü değeri, kalemin biriminde.
 *
 * @property array{id: int, valued_on: string, amount_minor: int, currency: string} $resource
 */
class NetWorthValueResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            'id' => (int) $r['id'],
            'valued_on' => (string) $r['valued_on'],
            'amount' => Money::decimal($r['amount_minor'], $r['currency']),
        ];
    }
}
