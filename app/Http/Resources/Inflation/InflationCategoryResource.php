<?php

namespace App\Http\Resources\Inflation;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Grubun içindeki bir kategori.
 *
 * @property array{id: int|null, name: string|null, spend_minor: int, chosen: bool, currency: string} $resource
 */
class InflationCategoryResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            /** Kategorisiz giderlerde null. */
            'id' => $r['id'] === null ? null : (int) $r['id'],
            'name' => $r['name'] === null ? null : (string) $r['name'],
            /** Penceredeki toplam gider. */
            'spend' => Money::decimal($r['spend_minor'], $r['currency']),
            /** Grup kullanıcı tarafından seçildiyse true, addan tahmin edildiyse false. */
            'chosen' => (bool) $r['chosen'],
        ];
    }
}
