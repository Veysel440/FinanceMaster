<?php

namespace App\Http\Resources\Recurring;

use App\Models\RecurringRule;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecurringRule */
class RecurringRuleResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'account_id' => $this->account_id,
            'account' => $this->account?->name,
            'category_id' => $this->category_id,
            'category' => $this->category?->name,
            /** Yazılan işlemlerin bağlanacağı proje. */
            'project_id' => $this->project_id === null ? null : (int) $this->project_id,
            /** @var 'income'|'expense' */
            'type' => $this->type,
            /** Ondalık metin ("150.50"), hesabın para biriminde. */
            'amount' => $this->amount->toDecimal(),
            /** Tutar her dönem değişir; `amount` son ödemelerin ortalamasıdır. */
            'amount_varies' => (bool) $this->amount_varies,
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            'description' => $this->description,
            /** @var 'weekly'|'monthly'|'yearly' */
            'frequency' => $this->frequency,
            'interval' => $this->interval,
            'start_date' => $this->start_date->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            /** İptal için son gün (deneme bitişi, yenileme öncesi); yalnız hatırlatılır. */
            'cancel_by' => $this->cancel_by?->format('Y-m-d'),
            /** Sıradaki tekrar; kural bittiyse null. */
            'next_run_on' => $this->next_run_on?->format('Y-m-d'),
            'paused' => $this->paused_at !== null,
            /** Şimdiye kadar yazılan tekrar sayısı. */
            'occurrence_count' => $this->occurrence_count,
        ];
    }
}
