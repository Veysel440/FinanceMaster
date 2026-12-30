<?php

namespace App\Http\Resources\Report;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Services\Insights\PeriodReport;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property array<string, mixed> $resource YearReview::build sonucu. */
class YearReviewResource extends JsonResource
{
    /** @param  array<string, mixed>  $review */
    public function __construct(array $review, private string $currency)
    {
        parent::__construct($review);
    }

    public function toArray($request)
    {
        $currency = Currency::from($this->currency);
        $decimal = fn (int $minor): string => Money::ofMinor($minor, $currency)->toDecimal();
        $month = fn (?array $m): ?array => $m === null ? null : ['month' => $m['month']->format('Y-m'), 'income' => $decimal($m['income']), 'expense' => $decimal($m['expense'])];
        $totals = $this->resource['report']['totals'];
        $window = $this->resource['window'];

        return [
            /** Y-m-d. */
            'from' => $window['start']->toDateString(),
            'to' => $window['end']->toDateString(),
            'compared_from' => $window['prevStart']->toDateString(),
            'compared_to' => $window['prevEnd']->toDateString(),
            'income' => $decimal($totals['income']),
            'expense' => $decimal($totals['expense']),
            'net' => $decimal($totals['net']),
            /** @var int|null Önceki yılın aynı günlerine göre yüzde; o dönem sıfırsa null. */
            'income_change' => PeriodReport::change($totals['income'], $totals['prevIncome']),
            /** @var int|null */
            'expense_change' => PeriodReport::change($totals['expense'], $totals['prevExpense']),
            'previous_income' => $decimal($totals['prevIncome']),
            'previous_expense' => $decimal($totals['prevExpense']),
            /** @var int|null Yüzde; gelir yoksa null. */
            'saving_rate' => $totals['savingRate'],
            /** Kurala bağlı giderler: abonelik, fatura, kira. */
            'recurring_expense' => $decimal($this->resource['recurring']),
            /** @var list<array{category_id: int|null, name: string, amount: string, share: int, change: int|null}> Büyükten küçüğe; `share` ve `change` yüzde. */
            'categories' => array_map(fn (array $c) => [
                'category_id' => $c['id'], 'name' => $c['name'], 'amount' => $decimal($c['minor']), 'share' => $c['share'], 'change' => $c['change'],
            ], $this->resource['report']['categories']),
            /** @var list<array{month: string, income: string, expense: string}> */
            'months' => array_map($month, $this->resource['months']),
            /** @var array{month: string, income: string, expense: string}|null En çok para kalan ay. */
            'best_month' => $month($this->resource['best']),
            /** @var array{month: string, income: string, expense: string}|null En çok harcanan ay. */
            'costliest_month' => $month($this->resource['costliest']),
            /** @var list<array{transaction_id: int, date: string, description: string|null, category: string|null, amount: string}> */
            'biggest_expenses' => array_map(fn (array $t) => [
                'transaction_id' => $t['id'], 'date' => $t['date'], 'description' => $t['description'], 'category' => $t['category'], 'amount' => $decimal($t['minor']),
            ], $this->resource['biggest']),
            /** Başka para birimindeki kayıt sayısı; bu özete girmez. */
            'other_currency_count' => (int) $this->resource['report']['otherCurrency'],
        ];
    }
}
