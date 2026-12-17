<?php

namespace App\Http\Resources\Budget;

use App\Models\Budget;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Budget */
class BudgetResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'category' => $this->category ? $this->category->name : null,
            'category_id' => $this->category_id,
            /** Aylık limit, ondalık metin ("5000.00"). */
            'amount' => $this->amount->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            /** Dönemin adı olan ay ("2026-12"). */
            'month' => $this->month->format('Y-m'),
            /**
             * Harcamanın sayıldığı ilk ve son gün; varsayılan takvim ayıdır (ADR 0039).
             *
             * @var array{start: string, end: string}|null
             */
            'period' => $this->period ?? null,
            /**
             * Dönemin harcama durumu; tutarlar ondalık metin ("450.00").
             *
             * @var array{status: 'ok'|'exceeded', spent: string, remaining: string, percent: string, message: string}|null
             */
            'status' => $this->status ?? null,
        ];
    }
}
