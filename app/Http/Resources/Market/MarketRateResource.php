<?php

namespace App\Http\Resources\Market;

use App\Domain\Market\DecimalText;
use App\Services\Market\StoredRate;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Son alınan altın ya da döviz fiyatı, TL (ADR 0034).
 *
 * @property StoredRate $resource
 */
class MarketRateResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            /** @var 'gold'|'quarter'|'half'|'full'|'republic'|'gold_22'|'silver'|'usd'|'eur'|'gbp'|'chf'|'rub'|'kwd'|'sar'|'aud'|'cad' */
            'symbol' => $r->symbol,
            /** @var 'TRY' */
            'currency' => 'TRY',
            /** Bozdururken ele geçen birim fiyat, dört ondalık ("51.3161"). */
            'buy' => DecimalText::fromScaled($r->buy, 4),
            /** Alırken ödenen birim fiyat. */
            'sell' => DecimalText::fromScaled($r->sell, 4),
            /**
             * Günlük değişim, yüzde ("-1.54"); kaynak vermediyse null.
             *
             * @var string|null
             */
            'change' => $r->change === null ? null : DecimalText::fromScaled($r->change, 2),
            /** @var 'truncgil'|'tcmb' */
            'source' => $r->source,
            /** Kaynağın fiyata verdiği saat (piyasa saati). */
            'quoted_at' => $r->quotedAt->toIso8601String(),
            /** Kaynaktan en son başarıyla alındığı an. */
            'fetched_at' => $r->fetchedAt->toIso8601String(),
            /** Kaynaktan yenilenemiyor: fiyat güncel sayılmaz. */
            'stale' => $r->isStale(),
        ];
    }
}
