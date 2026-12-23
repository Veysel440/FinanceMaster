<?php

namespace App\Http\Resources\Scenario;

use App\Http\Resources\Planning\Money;
use App\Models\Scenario;
use App\Models\ScenarioChange;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * "Ya olursa" senaryosu (ADR 0035). Bütün tutarlar senaryonun birimindedir;
 * hesaplanan değerlerdir, gerçek kayıtlara yazılmaz.
 *
 * @mixin Scenario
 */
class ScenarioResource extends JsonResource
{
    public function toArray($request)
    {
        $c = $this->currency;
        $r = $this->comparison;
        $side = fn (array $s) => new ScenarioOutlookResource([...$s, 'currency' => $c]);

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** Başlangıç gününe göre değişiklikler. */
            'changes' => ScenarioChangeResource::collection($this->adjustments->map(fn (ScenarioChange $change) => [
                'change' => $change,
                'currency' => $c,
                'effect' => $r['result']['effects'][$change->id] ?? null,
                'limit' => $r['result']['limits'][$change->id] ?? null,
            ])),
            /** Bu birimde açık hesap var mı? Yoksa plan yalnızca borçlardan oluşur ve 0'dan başlar. */
            'has_account' => (bool) ($r['has_account'] ?? false),
            /** Değişiklikler olmadan beklenen seyir; bu birimde hesap ve borç kalmadıysa null. */
            'plan' => $r === null ? null : $side($r['plan']),
            /** Değişikliklerle beklenen seyir. */
            'result' => $r === null ? null : $side($r['result']),
            /** Dönem sonunda senaryo − plan; değişikliklerin `effect` toplamına eşittir. */
            'difference' => $r === null ? null : Money::decimal($r['result']['diff_minor'], $c),
            /** Yalnızca tek senaryo yanıtlarında: hedeflere ve acil durum fonuna etkisi. */
            'impact' => $this->when($this->impact !== null, fn () => new ScenarioImpactResource([...$this->impact, 'currency' => $c])),
        ];
    }
}
