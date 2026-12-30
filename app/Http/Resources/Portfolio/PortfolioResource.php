<?php

namespace App\Http\Resources\Portfolio;

use App\Domain\Market\DecimalText;
use App\Http\Resources\Planning\Money;
use App\Services\Market\RateHistory;
use App\Services\Market\StoredRate;
use App\Services\Portfolio\Asset;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Altın ve döviz portföyünün bugünkü durumu (ADR 0040). Bütün tutarlar TL'dir.
 *
 * @property array{held: list<array{asset: Asset, share: int, gain: int, points: int|null}>, value: int, cost: int, gain: int, points: int|null, realised: int, exact: bool, days: non-empty-list<string>, values: list<int>, costs: list<int>, rates: array<string, StoredRate>} $resource
 */
class PortfolioResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $days = $r['days'];
        $assets = array_map(fn (array $row) => [
            ...$row,
            'rate' => $r['rates'][$row['asset']->symbol] ?? null,
            // Yalnızca bugünkü fiyat; geçmiş ay sonlarınınki `history.exact`tır.
            'exact' => RateHistory::isNear($row['asset']->price['day'], end($days)),
        ], $r['held']);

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
            'exact' => ! in_array(false, array_column($assets, 'exact'), true),
            /** Elde bulunan varlıklar, değeri büyükten küçüğe. */
            'assets' => PortfolioAssetResource::collection($assets),
            /**
             * İlk kayıttan sonraki ay sonları (en çok 12) ve bugün. `exact` false ise bazı günlerin kayıtlı
             * fiyatı yoktur; o günlerde kullanıcının kendi işlem fiyatı kullanılmıştır.
             *
             * @var array{exact: bool, points: list<array{date: string, value: string, cost: string}>}
             */
            'history' => [
                'exact' => $r['exact'],
                'points' => array_map(fn (string $day, int $value, int $cost) => ['date' => $day, 'value' => Money::decimal($value, 'TRY'), 'cost' => Money::decimal($cost, 'TRY')], $days, $r['values'], $r['costs']),
            ],
        ];
    }
}
