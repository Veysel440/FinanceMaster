<?php

namespace App\Http\Resources\Report;

use App\Domain\Money\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dönem özeti; tutarlar diğer kaynaklarla aynı biçimde ondalık metindir ("1250.50").
 * Yalnızca kullanıcının para birimindeki işlemler sayılır; transferler dahil değildir.
 *
 * @property array{income: Money, expense: Money, balance: Money} $resource
 */
class ReportSummaryResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'income' => $this->resource['income']->toDecimal(),
            'expense' => $this->resource['expense']->toDecimal(),
            'balance' => $this->resource['balance']->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->resource['income']->currency->value,
        ];
    }
}
