<?php

namespace App\Http\Resources\AuditLog;

use App\Models\AuditLog;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLog */
class AuditLogResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            /** Örn. transaction.created, transfer.deleted, account.archived. */
            'action' => $this->action,
            /** @var 'transaction'|'transfer'|'account'|'budget'|'goal'|'goal_contribution'|'recurring_rule'|'installment_plan'|'transaction_rule'|'net_worth_item'|'net_worth_value' */
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            /**
             * Değişen alanların önceki değerleri. Tutarlar alt birim (`*_minor`, kuruş) cinsindendir.
             *
             * @var array<string, mixed>|null
             */
            'before' => $this->before,
            /** @var array<string, mixed>|null */
            'after' => $this->after,
            'request_id' => $this->request_id,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
