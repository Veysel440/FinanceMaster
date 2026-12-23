<?php

namespace App\Http\Resources\Budget;

use App\Http\Resources\Planning\Money;
use App\Models\BudgetRollover;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kategorinin devir kuralı (ADR 0041). Devreden tutar bütçenin kendisindedir.
 *
 * @mixin BudgetRollover
 */
class BudgetRolloverResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'category_id' => $this->category_id,
            /** @var string|null */
            'category' => $this->category?->name,
            /**
             * Kural yalnızca bu birimdeki bütçelere uygulanır.
             *
             * @var 'TRY'|'USD'|'EUR'
             */
            'currency' => $this->currency,
            /** @var 'surplus'|'both' */
            'mode' => $this->mode->value,
            /** Bir dönemden ötekine geçebilecek en çok artan; sınır yoksa null. */
            'cap' => $this->cap_minor === null ? null : Money::decimal($this->cap_minor, $this->currency),
            /** Kalanı ilk kez devredilecek dönem ("2026-11"). */
            'starts' => $this->starts_month->format('Y-m'),
        ];
    }
}
