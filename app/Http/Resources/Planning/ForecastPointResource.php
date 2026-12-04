<?php

namespace App\Http\Resources\Planning;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tahminde bir günün bakiyesi.
 *
 * @property array{date: string, expected_minor: int, low_minor: int, high_minor: int, currency: string} $resource
 */
class ForecastPointResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            'date' => (string) $r['date'],
            'expected' => Money::decimal($r['expected_minor'], $r['currency']),
            /** Kötümser: en yüksek günlük harcamayla. */
            'low' => Money::decimal($r['low_minor'], $r['currency']),
            /** İyimser: en düşük günlük harcamayla. */
            'high' => Money::decimal($r['high_minor'], $r['currency']),
        ];
    }
}
