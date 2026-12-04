<?php

namespace App\Http\Resources\Account;

use App\Models\Account;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Account */
class AccountResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            /** @var 'cash'|'bank'|'credit_card'|'savings' */
            'type' => $this->type,
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            /** Ondalık metin ("1250.00"). */
            'opening_balance' => $this->opening_balance->toDecimal(),
            /**
             * Açılış + gelir − gider ± transferler. Kredi kartında negatif değer borçtur.
             *
             * @var string
             */
            'balance' => $this->balance?->toDecimal() ?? $this->opening_balance->toDecimal(),
            'archived' => $this->archived_at !== null,
        ];
    }
}
