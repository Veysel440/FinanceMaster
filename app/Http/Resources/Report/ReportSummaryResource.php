<?php

namespace App\Http\Resources\Report;


use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dönem özeti; tutarlar diğer kaynaklarla aynı biçimde ondalık metindir ("1250.50").
 *
 * @property array{income: float|int|string, expense: float|int|string, balance: float|int|string} $resource
 */
class ReportSummaryResource extends JsonResource
{
    private static function money(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    public function toArray($request)
    {
        return [
            'income'  => self::money($this->resource['income']),
            'expense' => self::money($this->resource['expense']),
            'balance' => self::money($this->resource['balance']),
        ];
    }
}
