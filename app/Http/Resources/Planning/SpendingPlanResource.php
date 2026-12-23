<?php

namespace App\Http\Resources\Planning;

use App\Models\SpendingPlanSetting;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Harcama planı. `plan` yalnızca hesaplanabildiyse doludur.
 *
 * @property array<string, mixed> $resource
 */
class SpendingPlanResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        /** @var SpendingPlanSetting $s */
        $s = $r['settings'];
        $c = (string) $r['currency'];

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** @var 'ok'|'needs_period'|'no_account' */
            'status' => $r['status'],
            'settings' => [
                /** @var 'auto'|'date'|'rule'|'period' */
                'source' => (string) $s->source,
                /** @var string|null */
                'payday' => $s->payday?->toDateString(),
                /** @var int|null */
                'recurring_rule_id' => $s->recurring_rule_id,
                /** @var int|null */
                'period_days' => $s->period_days,
                /** @var string|null */
                'reserve' => $s->reserve_minor === null ? null : Money::decimal($s->reserve_minor, $c),
                /** @var string|null */
                'savings' => $s->savings_minor === null ? null : Money::decimal($s->savings_minor, $c),
                /** @var list<int> */
                'account_ids' => $r['account_ids'],
            ],
            'plan' => $r['status'] === 'ok' ? new SpendingPlanFiguresResource($r) : null,
        ];
    }
}
