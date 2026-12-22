<?php

namespace App\Http\Resources\Portfolio;

use App\Domain\Market\DecimalText;
use App\Http\Resources\Planning\Money;
use App\Services\Market\StoredRate;
use App\Services\Portfolio\Asset;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Altın ve döviz portföyünün bugünkü durumu (ADR 0040). Bütün tutarlar TL'dir.
 *
 * @property array{held: list<array{asset: Asset, share: int, gain: int, points: int|null}>, value: int, cost: int, gain: int, points: int|null, realised: int, exact: bool, rates: array<string, StoredRate>} $resource
 */
class PortfolioResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $assets = array_map(fn (array $row) => [...$row, 'rate' => $r['rates'][$row['asset']->symbol] ?? null], $r['held']);

        return [
            /** @var 'TRY' */
            'currency' => 'TRY',
            /** Eldekiler bugün bozdurulsa ele geçecek tutar. */
            'value' => Money::decimal($r['value'], 'TRY'),
            /** Eldekilerin maliyeti, masraflar dahil. */
            'cost' => Money::decimal($r['cost'], 'TRY'),
            /** Eldekilerin kârı; zararda eksi. */
            'gain' => Money::decimal($r['gain'], 'TRY'),
            /**
             * Kârın maliyete oranı, yüzde ("17.6"); eldeki yoksa null.
             *
             * @var string|null
             */
            'gain_percent' => $r['points'] === null ? null : DecimalText::fromScaled($r['points'], 1),
            /** Bugüne kadarki satışların kârı, elde kalmayan varlıklar dahil. */
            'realised_gain' => Money::decimal($r['realised'], 'TRY'),
            /** Eldekilerden birinin fiyatı güncel değil: toplam yaklaşıktır. */
            'stale' => array_filter($assets, fn (array $row) => PortfolioAssetResource::isStale($row['rate'])) !== [],
            /** Her varlığın yakın tarihli bir fiyatı var. */
            'exact' => (bool) $r['exact'],
            /** Elde bulunan varlıklar, değeri büyükten küçüğe. */
            'assets' => PortfolioAssetResource::collection($assets),
        ];
    }
}
