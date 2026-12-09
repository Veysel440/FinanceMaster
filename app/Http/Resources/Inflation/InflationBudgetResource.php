<?php

namespace App\Http\Resources\Inflation;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Gelecek ay için enflasyona göre bütçe önerisi.
 *
 * @property array{budget_id: int, category_id: int, category: string, group: string, monthly_rate: float, limit_minor: int, suggested_minor: int, month: string, currency: string} $resource
 */
class InflationBudgetResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $c = $r['currency'];

        return [
            /** Önerinin dayandığı bu ayın bütçesi. */
            'budget_id' => (int) $r['budget_id'],
            'category_id' => (int) $r['category_id'],
            'category' => (string) $r['category'],
            /** @var 'general'|'food'|'alcohol_tobacco'|'clothing'|'housing'|'furnishing'|'health'|'transport'|'communication'|'recreation'|'education'|'restaurants'|'insurance_finance'|'personal_care' */
            'group' => (string) $r['group'],
            /** Grubun son 3 ay ortalama aylık değişimi, yüzde. */
            'monthly_rate' => round((float) $r['monthly_rate'], 2),
            'limit' => Money::decimal($r['limit_minor'], $c),
            'suggested' => Money::decimal($r['suggested_minor'], $c),
            /** Önerinin ayı, "2027-01". */
            'month' => (string) $r['month'],
        ];
    }
}
