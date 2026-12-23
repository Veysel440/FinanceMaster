<?php

namespace App\Http\Resources\Recurring;

use App\Models\RecurringPending;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecurringPending */
class RecurringPendingResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'recurring_rule_id' => $this->recurring_rule_id,
            /** Faturanın günü (Y-m-d). */
            'due_on' => $this->due_on->toDateString(),
            'rule' => new RecurringRuleResource($this->rule),
        ];
    }
}
