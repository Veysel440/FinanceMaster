<?php

namespace App\Http\Resources\Inflation;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kişisel ve resmî aylık enflasyon.
 *
 * @property array{period: string, personal: float, official: float} $resource
 */
class InflationMonthResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            /** "2026-11" */
            'period' => (string) $this->resource['period'],
            /** Kullanıcının sepetiyle aylık değişim, yüzde. */
            'personal' => round((float) $this->resource['personal'], 2),
            /** Resmî TÜFE aylık değişimi, yüzde. */
            'official' => round((float) $this->resource['official'], 2),
        ];
    }
}
