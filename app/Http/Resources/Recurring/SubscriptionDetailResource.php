<?php

namespace App\Http\Resources\Recurring;

use App\Http\Resources\Planning\Money;
use App\Models\RecurringRule;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Aboneliğe verilen işaretler ve durumu.
 *
 * @property RecurringRule $resource
 */
class SubscriptionDetailResource extends JsonResource
{
    public function toArray($request)
    {
        $d = $this->resource->detail;

        return [
            'rule_id' => (int) $this->resource->id,
            'paused' => $this->resource->isPaused(),
            /** @var 'often'|'sometimes'|'unused'|'unsure'|null */
            'usage' => $d?->usage,
            /** @var 'high'|'medium'|'low'|null */
            'importance' => $d?->importance,
            /** @var string|null */
            'trial_ends_on' => $d?->trial_ends_on?->toDateString(),
            /** @var string|null Elle yazılan başka fiyat. */
            'alternative_amount' => $d?->alternative_minor === null ? null : Money::decimal($d->alternative_minor, $this->resource->currency),
            /** @var 'monthly'|'yearly'|null */
            'alternative_period' => $d?->alternative_period,
            /** @var string|null Kullanıcının iptal bildirdiği gün. */
            'cancelled_on' => $d?->cancelled_on?->toDateString(),
            /** @var string|null */
            'restarted_on' => $d?->restarted_on?->toDateString(),
        ];
    }
}
