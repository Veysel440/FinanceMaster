<?php

namespace App\Http\Resources\Rent;

use App\Http\Resources\Planning\Money;
use App\Models\RecurringRule;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kira olarak eklenebilecek düzenli ödeme (ADR 0085).
 *
 * @mixin RecurringRule
 */
class RentCandidateResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'recurring_rule_id' => (int) $this->id,
            'name' => (string) ($this->description ?: $this->category?->name),
            /** Aylık tutar, TL. */
            'amount' => Money::decimal($this->amount->minor, 'TRY'),
        ];
    }
}
