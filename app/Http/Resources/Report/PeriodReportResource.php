<?php

namespace App\Http\Resources\Report;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Services\Insights\PeriodReport;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property array<string, mixed> $resource PeriodReport::build sonucu ve `window`. */
class PeriodReportResource extends JsonResource
{
    /** @param  array<string, mixed>  $report */
    public function __construct(array $report, private string $currency)
    {
        parent::__construct($report);
    }

    public function toArray($request)
    {
        $currency = Currency::from($this->currency);
        $decimal = fn (int $minor): string => Money::ofMinor($minor, $currency)->toDecimal();
        ['totals' => $totals, 'window' => $window] = $this->resource;
        $moved = fn (?array $c): ?array => $c === null ? null : ['name' => $c['name'], 'amount' => $decimal(abs($c['delta']))];

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            /** Y-m-d. */
            'from' => $window['start']->toDateString(),
            'to' => $window['end']->toDateString(),
            /** Kıyaslanan, aynı sayıda günlük önceki dönem. */
            'compared_from' => $window['prevStart']->toDateString(),
            'compared_to' => $window['prevEnd']->toDateString(),
            'income' => $decimal($totals['income']),
            'expense' => $decimal($totals['expense']),
            'net' => $decimal($totals['net']),
            'previous_income' => $decimal($totals['prevIncome']),
            'previous_expense' => $decimal($totals['prevExpense']),
            'previous_net' => $decimal($totals['prevNet']),
            /** @var int|null Önceki döneme göre yüzde; o dönem sıfırsa null. */
            'income_change' => PeriodReport::change($totals['income'], $totals['prevIncome']),
            /** @var int|null */
            'expense_change' => PeriodReport::change($totals['expense'], $totals['prevExpense']),
            /** @var int|null Yüzde; gelir yoksa null. */
            'saving_rate' => $totals['savingRate'],
            /** @var list<array{category_id: int|null, name: string, amount: string, share: int, change: int|null}> Büyükten küçüğe; `share` ve `change` yüzde. */
            'categories' => array_map(fn (array $c) => [
                'category_id' => $c['id'], 'name' => $c['name'], 'amount' => $decimal($c['minor']), 'share' => $c['share'], 'change' => $c['change'],
            ], $this->resource['categories']),
            /** @var array{name: string, amount: string}|null Gideri en çok artan kategori ve artış. */
            'rising' => $moved($this->resource['rising']),
            /** @var array{name: string, amount: string}|null Gideri en çok azalan kategori ve azalış. */
            'falling' => $moved($this->resource['falling']),
            /** @var list<array{month: string, income: string, expense: string}> Dönemin son ayında biten 12 ay. */
            'trend' => array_map(fn (array $m) => ['month' => $m['month']->format('Y-m'), 'income' => $decimal($m['income']), 'expense' => $decimal($m['expense'])], $this->resource['trend']),
            /** Dönemde başka para birimindeki kayıt sayısı; bu rapora girmez. */
            'other_currency_count' => (int) $this->resource['otherCurrency'],
        ];
    }
}
