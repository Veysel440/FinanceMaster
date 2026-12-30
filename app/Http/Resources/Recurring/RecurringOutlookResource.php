<?php

namespace App\Http\Resources\Recurring;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bir para biriminde düzenli işlemlerin ileriye bakışı (App\Services\Insights\RecurringOutlook).
 *
 * @property array{currency: string, thisMonth: array{income: int, expense: int, count: int}, nextMonth: array{income: int, expense: int, count: int}, monthly: array{income: int, expense: int}} $resource
 */
class RecurringOutlookResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $sums = fn (array $s) => ['income' => Money::decimal($s['income'], $r['currency']), 'expense' => Money::decimal($s['expense'], $r['currency'])];

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $r['currency'],
            /**
             * Bu ay henüz yazılmamış tekrarların toplamı ve sayısı.
             *
             * @var array{income: string, expense: string, count: int}
             */
            'this_month' => [...$sums($r['thisMonth']), 'count' => $r['thisMonth']['count']],
            /**
             * Gelecek ayın tekrarları.
             *
             * @var array{income: string, expense: string, count: int}
             */
            'next_month' => [...$sums($r['nextMonth']), 'count' => $r['nextMonth']['count']],
            /**
             * Ortalama aylık yük; aşağı yuvarlanır.
             *
             * @var array{income: string, expense: string}
             */
            'monthly' => $sums($r['monthly']),
        ];
    }
}
