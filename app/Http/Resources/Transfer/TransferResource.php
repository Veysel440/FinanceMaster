<?php

namespace App\Http\Resources\Transfer;

use App\Models\Transfer;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Transfer */
class TransferResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            /** Altın/döviz satışında boştur: para portföyden gelir (ADR 0040). */
            'from_account_id' => $this->from_account_id,
            /** @var string|null */
            'from_account' => $this->fromAccount?->name,
            /** Altın/döviz alışında boştur: para portföye gider (ADR 0040). */
            'to_account_id' => $this->to_account_id,
            /** @var string|null */
            'to_account' => $this->toAccount?->name,
            /** Ondalık metin ("250.00"). */
            'amount' => $this->amount->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            'date' => $this->date->format('Y-m-d'),
            'description' => $this->description,
            /**
             * Otomatik birikimden geldiyse hedefin kimliği: transfer silinmez,
             * hedefin otomatik birikimi geri alınır (ADR 0032).
             *
             * @var int|null
             */
            'autosave_goal_id' => $this->getAttribute('autosave_goal_id'),
            /**
             * Altın/döviz alış ya da satışından geldiyse kaydın kimliği: transfer
             * silinmez, portföydeki kayıt düzeltilir ya da silinir (ADR 0040).
             *
             * @var int|null
             */
            'portfolio_trade_id' => $this->getAttribute('portfolio_trade_id'),
        ];
    }
}
