<?php

namespace App\Http\Resources\Inflation;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Sepetteki bir TÜFE grubu.
 *
 * @property array{group: string, weight: float, change: float, contribution: float, spend_minor: int, categories: list<array<string, mixed>>, currency: string} $resource
 */
class InflationGroupResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            /** @var 'general'|'food'|'alcohol_tobacco'|'clothing'|'housing'|'furnishing'|'health'|'transport'|'communication'|'recreation'|'education'|'restaurants'|'insurance_finance'|'personal_care' */
            'group' => (string) $r['group'],
            /** Harcama içindeki payı, yüzde. */
            'weight' => round((float) $r['weight'] * 100, 2),
            /** Grubun pencere boyunca resmî değişimi, yüzde. */
            'change' => round((float) $r['change'], 2),
            /** Kişisel enflasyona katkısı, puan. Katkıların toplamı kişisel enflasyondur. */
            'contribution' => round((float) $r['contribution'], 2),
            'spend' => Money::decimal($r['spend_minor'], $r['currency']),
            /** Büyükten küçüğe. */
            'categories' => InflationCategoryResource::collection(array_map(fn (array $c) => [...$c, 'currency' => $r['currency']], $r['categories'])),
        ];
    }
}
