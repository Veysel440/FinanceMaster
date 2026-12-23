<?php

namespace App\Http\Resources\Scenario;

use App\Http\Resources\Planning\ForecastPointResource;
use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bir bakiye çizgisinin özeti.
 *
 * @property array{end_minor: int, lowest: array{date: string, minor: int}, first_negative: string|null, verdict: string, points: list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>, currency: string} $resource
 */
class ScenarioOutlookResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $c = $r['currency'];

        return [
            /** Dönem sonunda beklenen bakiye. */
            'end_balance' => Money::decimal($r['end_minor'], $c),
            /** Beklenen bakiyenin en düşük olduğu gün. */
            'lowest' => [
                'date' => (string) $r['lowest']['date'],
                'balance' => Money::decimal($r['lowest']['minor'], $c),
            ],
            /**
             * Beklenen bakiyenin ilk kez eksiye düştüğü gün.
             *
             * @var string|null
             */
            'first_negative_on' => $r['first_negative'],
            /**
             * ok: en yüksek günlük harcamayla bile yeter. tight: yalnızca o durumda yetmez. short: beklenen seyir eksiye düşer.
             *
             * @var 'ok'|'tight'|'short'
             */
            'verdict' => $r['verdict'],
            /** Gün gün bakiye; yalnızca tek senaryo okunurken gelir. */
            'points' => $this->when(
                $request->routeIs('api.scenarios.show'),
                fn () => ForecastPointResource::collection(array_map(fn (array $p) => [...$p, 'currency' => $c], $r['points'])),
            ),
        ];
    }
}
