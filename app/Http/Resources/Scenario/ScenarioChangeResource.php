<?php

namespace App\Http\Resources\Scenario;

use App\Http\Resources\Planning\Money;
use App\Models\ScenarioChange;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Senaryodaki tek değişiklik; tutarlar senaryonun birimindedir.
 *
 * @property array{change: ScenarioChange, currency: string, effect: int|null, limit: array{max_minor: int, earliest: string|null}|null} $resource
 */
class ScenarioChangeResource extends JsonResource
{
    public function toArray($request)
    {
        $change = $this->resource['change'];
        $limit = $this->resource['limit'];
        $m = fn (?int $minor): ?string => $minor === null ? null : Money::decimal($minor, $this->resource['currency']);

        return [
            'id' => (int) $change->id,
            /** @var 'once_out'|'once_in'|'monthly_out'|'monthly_in'|'monthly_save'|'rule_amount'|'rule_percent'|'rule_stop'|'spending' */
            'kind' => $change->kind->value,
            /** @var string|null */
            'label' => $change->label,
            'amount' => $m($change->amount_minor),
            /**
             * Yüzdenin yönü; yüzdesi olmayan türde null.
             *
             * @var 'up'|'down'|null
             */
            'direction' => $change->percent === null ? null : ($change->percent < 0 ? 'down' : 'up'),
            /**
             * Artı yüzde.
             *
             * @var int|null
             */
            'percent' => $change->percent === null ? null : abs($change->percent),
            /**
             * Değişen düzenli işlem; rule_* türünde null ise işlem silinmiştir ve değişiklik etkisizdir.
             *
             * @var int|null
             */
            'recurring_rule_id' => $change->recurring_rule_id,
            'starts_on' => $change->starts_on->format('Y-m-d'),
            /**
             * Kaç ay sürer; null ise dönem boyunca.
             *
             * @var int|null
             */
            'months' => $change->months,
            /** Dönem sonu bakiyesine etkisi (eksi: azaltır). */
            'effect' => $m($this->resource['effect']),
            /** Bakiyeyi eksiye düşürmeyen en büyük tutar; yalnızca dönem içinde ödenen yeni giderde dolu. */
            'max_amount' => $m($limit['max_minor'] ?? null),
            /**
             * Bakiyeyi eksiye düşürmeden ödenebileceği ilk gün; yalnızca once_out türünde, dönem içinde böyle bir gün varsa.
             *
             * @var string|null
             */
            'earliest_on' => $limit['earliest'] ?? null,
        ];
    }
}
