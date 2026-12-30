<?php

namespace App\Http\Resources\Stock;

use App\Models\Stock;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Stock */
class StockResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            /** Bugünkü işlem kodu ("THYAO"). */
            'code' => (string) $this->live_code,
            /** @var string|null Elle eklenen kodun adı, liste yenilenince gelir. */
            'name' => $this->name,
        ];
    }
}
