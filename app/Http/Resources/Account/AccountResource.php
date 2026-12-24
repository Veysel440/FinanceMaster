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
             * Bugüne kadar: açılış + gelir − gider ± transferler. Kredi kartında negatif değer borçtur.
             *
             * @var string
             */
            'balance' => $this->balance?->toDecimal() ?? $this->opening_balance->toDecimal(),
            /**
             * İleri tarihli (henüz gerçekleşmemiş) hareketlerin neti; bakiyeye dahil değildir.
             *
             * @var string
             */
            'upcoming' => $this->upcoming?->toDecimal() ?? '0.00',
            'archived' => $this->archived_at !== null,
            /** Yalnızca kredi kartında dolu: hesap kesim günü (1–31); kısa ayda ayın son günü. */
            'statement_day' => $this->statement_day,
            /** Yalnızca kredi kartında dolu: son ödeme, kesimden kaç gün sonra. */
            'payment_due_days' => $this->payment_due_days,
            /**
             * Son ödeme günü tatile gelirse: `none` kaymaz, `after` sonraki iş gününe kayar.
             *
             * @var 'none'|'after'
             */
            'due_shift' => $this->due_shift->value,
            /** Yalnızca kredi kartında dolu: kart limiti, ondalık metin. */
            'credit_limit' => $this->credit_limit?->toDecimal(),
            /** Kartın son 4 hanesi; SMS'teki kart bu alanla eşleşir (ADR 0021). */
            'card_last_four' => $this->card_last_four,
        ];
    }
}
