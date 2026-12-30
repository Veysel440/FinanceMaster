<?php

namespace App\Http\Resources\Portfolio;

use App\Domain\Market\DecimalText;
use App\Domain\Money\IntegerMath;
use App\Domain\Portfolio\Trade;
use App\Http\Resources\Market\MarketRateResource;
use App\Http\Resources\Planning\Money;
use App\Services\Market\StoredRate;
use App\Services\Portfolio\Asset;
use App\View\AssetText;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Elde bulunan altın, gümüş ya da döviz.
 *
 * @property array{asset: Asset, share: int, gain: int, points: int|null, exact: bool, rate: StoredRate|null} $resource
 */
class PortfolioAssetResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $a = $r['asset'];

        return [
            /** @var 'gold'|'quarter'|'half'|'full'|'republic'|'gold_22'|'silver'|'usd'|'eur'|'gbp'|'chf'|'rub'|'kwd'|'sar'|'aud'|'cad' */
            'symbol' => $a->symbol,
            /** Gram, adet ya da döviz tutarı; sondaki sıfırlar yazılmaz ("12.5"). */
            'quantity' => AssetText::decimal($a->quantity(), 'en', grouped: false),
            'value' => Money::decimal($a->value(), 'TRY'),
            'cost' => Money::decimal($a->cost(), 'TRY'),
            /** Birim başına ortalama maliyet, dört ondalık. */
            'average_cost' => DecimalText::fromScaled(IntegerMath::mulDiv($a->cost(), Trade::UNIT * 100, $a->quantity()), 4),
            /** Zararda eksi. */
            'gain' => Money::decimal($r['gain'], 'TRY'),
            /** @var string|null */
            'gain_percent' => $r['points'] === null ? null : DecimalText::fromScaled($r['points'], 1),
            /** Portföydeki payı, yüzde ("42.5"). */
            'share_percent' => DecimalText::fromScaled($r['share'], 1),
            /** Bu varlığın satışlarından kâr. */
            'realised_gain' => Money::decimal($a->gain(), 'TRY'),
            /** Değerin hesaplandığı birim fiyat (alış, dört ondalık) ve ait olduğu gün. */
            'price' => DecimalText::fromScaled($a->price['price'], 4),
            'price_on' => $a->price['day'],
            /**
             * trade: kayıtlı piyasa fiyatı yok, kendi son işlem fiyatın kullanıldı.
             *
             * @var 'market'|'trade'
             */
            'price_source' => $a->price['market'] ? 'market' : 'trade',
            /** Fiyat şu an yenilenemiyor: değer yaklaşıktır. */
            'stale' => self::isStale($r['rate']),
            /** Fiyat yakın bir günün mü; değilse değer yaklaşıktır. */
            'exact' => (bool) $r['exact'],
            /** Son alınan piyasa fiyatı; hiç alınmadıysa ya da kaynak bu varlığı bıraktıysa null. */
            'rate' => $r['rate'] === null ? null : new MarketRateResource($r['rate']),
        ];
    }

    public static function isStale(?StoredRate $rate): bool
    {
        return $rate === null || $rate->isStale();
    }
}
