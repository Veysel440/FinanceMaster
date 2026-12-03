<?php

namespace App\Http\Resources\Budget;

use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Budget */
class BudgetResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id'         => $this->id,
            'category'   => $this->category ? $this->category->name : null,
            'category_id'=> $this->category_id,
            'amount'     => $this->amount,
            'month'      => $this->month->format('Y-m'),
            /**
             * Bu ayın harcama durumu; tutarlar ondalık metin ("450.00").
             *
             * @var array{status: 'ok'|'exceeded'|'error', spent: string, remaining: string, percent: string, message: string}|null
             */
            'status'     => $this->status ?? null,
        ];
    }
}
