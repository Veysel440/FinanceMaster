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
            /** Para başka bir hesaptan gelmediyse boştur: altın, döviz ya da hisse satışı (ADR 0040, 0078), borç ya da alacak (ADR 0043). */
            'from_account_id' => $this->from_account_id,
            /** @var string|null */
            'from_account' => $this->fromAccount?->name,
            /** Para başka bir hesaba gitmediyse boştur: altın, döviz ya da hisse alışı (ADR 0040, 0078), borç ya da alacak (ADR 0043). */
            'to_account_id' => $this->to_account_id,
            /** @var string|null */
            'to_account' => $this->toAccount?->name,
            /** Ondalık metin ("250.00"). */
            'amount' => $this->amount->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            /** Alan hesaba giren tutar; para birimleri aynıysa `amount` ile aynıdır (ADR 0076). */
            'to_amount' => $this->to_amount->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'to_currency' => $this->to_amount->currency->value,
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
            /**
             * Hisse alış ya da satışından geldiyse kaydın kimliği: transfer silinmez,
             * hissenin sayfasındaki kayıt düzeltilir ya da silinir (ADR 0078).
             *
             * @var int|null
             */
            'stock_trade_id' => $this->getAttribute('stock_trade_id'),
            /**
             * Kredinin anapara ödemesi ya da kullanılan kredi parasıysa kredi:
             * transfer silinmez, krediden yönetilir (ADR 0043).
             *
             * @var int|null
             */
            'loan_id' => $this->getAttribute('loan_id'),
            /**
             * Kişiyle borç ya da geri ödemesiyse kayıt: transfer silinmez, borçtan yönetilir (ADR 0043).
             *
             * @var int|null
             */
            'personal_debt_id' => $this->getAttribute('personal_debt_id'),
        ];
    }
}
