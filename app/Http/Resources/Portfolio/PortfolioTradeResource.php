<?php

namespace App\Http\Resources\Portfolio;

use App\Domain\Market\DecimalText;
use App\Http\Resources\Planning\Money;
use App\Models\PortfolioTrade;
use App\View\AssetText;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Alış ya da satış kaydı (ADR 0040). Tutarlar TL'dir.
 *
 * @mixin PortfolioTrade
 */
class PortfolioTradeResource extends JsonResource
{
    public function toArray($request)
    {
        $trade = $this->toTrade();

        return [
            'id' => (int) $this->id,
            /** @var 'gold'|'quarter'|'half'|'full'|'republic'|'gold_22'|'silver'|'usd'|'eur'|'gbp'|'chf'|'rub'|'kwd'|'sar'|'aud'|'cad' */
            'symbol' => $this->symbol->value,
            /** @var 'buy'|'sell' */
            'side' => $this->side,
            'traded_on' => $this->traded_on->format('Y-m-d'),
            /** Gram, adet ya da döviz tutarı; sondaki sıfırlar yazılmaz ("12.5"). */
            'quantity' => AssetText::decimal($this->quantity, 'en', grouped: false),
            /** Birim fiyat, dört ondalık ("5000.0000"). */
            'price' => DecimalText::fromScaled($this->price, 4),
            /** @var 'TRY' */
            'currency' => 'TRY',
            /** Miktar × fiyat, masrafsız. */
            'gross' => Money::decimal($trade->gross(), 'TRY'),
            /** İşçilik ya da komisyon. */
            'fee' => Money::decimal($this->fee_minor, 'TRY'),
            /** Alışta ödenen, satışta ele geçen tutar (masraf dahil). */
            'net' => Money::decimal(abs($trade->cash()), 'TRY'),
            /**
             * Satışın ortalama maliyete göre kârı; alışta null.
             *
             * @var string|null
             */
            'realised_gain' => $this->getAttribute('gain_minor') === null ? null : Money::decimal((int) $this->getAttribute('gain_minor'), 'TRY'),
            /**
             * Paranın çıktığı ya da girdiği hesap.
             *
             * @var int|null
             */
            'account_id' => $this->accountId(),
            /** @var int|null */
            'transfer_id' => $this->transfer_id,
            /** @var string|null */
            'note' => $this->note,
        ];
    }
}
