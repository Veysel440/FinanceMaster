<?php

namespace App\Http\Resources\Card;

use App\Models\InstallmentPlan;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InstallmentPlan */
class InstallmentPlanResource extends JsonResource
{
    public function toArray($request)
    {
        $schedule = $this->schedule();

        return [
            'id' => (int) $this->id,
            'account_id' => (int) $this->account_id,
            'account' => $this->account?->name,
            'category_id' => (int) $this->category_id,
            'category' => $this->category?->name,
            'description' => $this->description,
            /** Toplam tutar, ondalık metin. */
            'total' => $this->total->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            'installment_count' => (int) $this->installment_count,
            /** İlk taksit (bölünemeyen kuruşlar buna eklenir). */
            'first_installment' => $schedule->amount(1)->toDecimal(),
            /** Diğer taksitlerin her biri. */
            'installment' => $schedule->amount($this->installment_count)->toDecimal(),
            'purchase_date' => $this->purchase_date->format('Y-m-d'),
            /** Yazılmış taksit sayısı. */
            'posted_count' => (int) $this->posted_count,
            /** Henüz yazılmamış taksitlerin toplamı. */
            'remaining' => $this->remaining()->toDecimal(),
            /** Sıradaki taksitin tarihi; plan bittiyse null. */
            'next_charge_on' => $this->next_charge_on?->format('Y-m-d'),
            /** @var 'active'|'completed'|'cancelled' */
            'status' => $this->status,
        ];
    }
}
