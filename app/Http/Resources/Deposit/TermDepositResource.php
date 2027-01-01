<?php

namespace App\Http\Resources\Deposit;

use App\Http\Resources\Planning\Money;
use App\Models\TermDeposit;
use App\Support\BusinessDate;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vadeli hesap (ADR 0095, 0096). Oranlar yüzdedir: "42.50".
 *
 * @mixin TermDeposit
 */
class TermDepositResource extends JsonResource
{
    public function toArray($request)
    {
        $money = fn (int $minor) => Money::decimal($minor, $this->currency);
        $earnings = $this->earnings();

        return [
            'id' => (int) $this->id,
            'bank' => (string) $this->bank,
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            'principal' => $money($this->principal_minor),
            /** Yıllık brüt faiz ya da kâr payı. */
            'rate' => self::percent($this->rate),
            /**
             * Kullanıcının yazdığı kesinti; yasal oran kullanılıyorsa null.
             *
             * @var string|null
             */
            'tax_rate' => $this->tax_rate === null ? null : self::percent($this->tax_rate),
            /** Hesapta kullanılan kesinti. */
            'applied_tax_rate' => self::percent($this->taxRate()),
            'opened_on' => $this->opened_on->toDateString(),
            'matures_on' => $this->matures_on->toDateString(),
            'days' => $this->days(),
            /** Vadeye kalan gün; 0 bugün, eksi vadesi geçmiş. */
            'left' => (int) BusinessDate::today()->startOfDay()->diffInDays($this->matures_on),
            /** Vade sonuna kadar beklenirse: brüt getiri, vergi, net getiri ve anaparayla birlikte ele geçecek tutar. */
            'gross' => $money($earnings['gross']),
            'tax' => $money($earnings['tax']),
            'net' => $money($earnings['net']),
            'total' => $money($this->total()),
            /**
             * Paranın çıktığı hesap; yalnızca kayıtsa null.
             *
             * @var int|null
             */
            'account_id' => $this->openTransfer?->from_account_id,
            /**
             * Kapandıysa günü; sürüyorsa null.
             *
             * @var string|null
             */
            'closed_on' => $this->closed_on?->toDateString(),
            /**
             * Kapanınca ele geçen toplam, anapara dâhil.
             *
             * @var string|null
             */
            'received' => $this->received_minor === null ? null : $money($this->received_minor),
            /**
             * Kapanınca ele geçen getiri; anaparadan azı döndüyse eksi.
             *
             * @var string|null
             */
            'gain' => $this->received_minor === null ? null : $money($this->received_minor - $this->principal_minor),
        ];
    }

    private static function percent(int $basisPoints): string
    {
        return sprintf('%d.%02d', intdiv($basisPoints, 100), $basisPoints % 100);
    }
}
