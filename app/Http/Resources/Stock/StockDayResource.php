<?php

namespace App\Http\Resources\Stock;

use App\Models\StockDay;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockDay */
class StockDayResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => (int) $this->id,
            /** @var 'stock_ipo'|'stock_dividend'|'stock_report' */
            'kind' => $this->kind,
            /** Şirketin adı ya da hisse kodu. */
            'name' => (string) $this->name,
            'on_date' => $this->on_date->toDateString(),
        ];
    }
}
