<?php

namespace App\Http\Resources\Stock;

use App\Http\Resources\Planning\Money;
use App\Services\Stocks\StockStart;
use Illuminate\Http\Resources\Json\JsonResource;

/** "Borsaya başlamadan önce" (ADR 0097). Tutarlar TL. */
class StockStartResource extends JsonResource
{
    public function toArray($request)
    {
        $money = fn (int $minor) => Money::decimal($minor, 'TRY');
        ['fund' => $fund, 'cards' => $cards, 'cash' => $cash] = $this->resource;

        return [
            /** Nakit bölümünün baktığı gün sayısı. */
            'days' => StockStart::DAYS,
            /** @var array{chosen: bool, covered: array{months: int, days: int}|null, target_months: int} Zorunlu gider bilinmiyorsa `covered` null. */
            'fund' => $fund,
            /** @var array{debt: string, late: string, rate: string}|null TL kartı yoksa null. `rate` geciken kısma uygulanabilecek en yüksek aylık oran, yüzde. */
            'cards' => $cards === null ? null : ['debt' => $money($cards['debt_minor']), 'late' => $money($cards['late_minor']), 'rate' => sprintf('%d.%02d', intdiv($cards['rate'], 100), $cards['rate'] % 100)],
            /** @var array{now: string, payments: string, income: string}|null TL hesabı yoksa null. */
            'cash' => $cash === null ? null : ['now' => $money($cash['now_minor']), 'payments' => $money($cash['payments_minor']), 'income' => $money($cash['income_minor'])],
        ];
    }
}
