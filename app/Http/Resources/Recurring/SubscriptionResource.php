<?php

namespace App\Http\Resources\Recurring;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\RecurringRule;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{rule: RecurringRule, monthly: int, yearly: int, prices: list<array{date: string, minor: int}>, raised: array{minor: int, date: string, yearly_extra: int}|null} $resource
 */
class SubscriptionResource extends JsonResource
{
    public function toArray($request)
    {
        $rule = $this->resource['rule'];
        $decimal = fn (int $minor): string => Money::ofMinor($minor, Currency::from($rule->currency))->toDecimal();
        $raised = $this->resource['raised'];

        return [
            'rule' => new RecurringRuleResource($rule),
            /** Aylık ortalama yük. */
            'monthly' => $decimal($this->resource['monthly']),
            'yearly' => $decimal($this->resource['yearly']),
            /** @var list<array{date: string, amount: string}> Ödenen fiyatlar ve ilk görüldükleri gün, yeniden eskiye; en çok altı. */
            'prices' => array_map(fn (array $p) => ['date' => $p['date'], 'amount' => $decimal($p['minor'])], $this->resource['prices']),
            /** @var array{amount: string, date: string, yearly_extra: string}|null Son ödeme kuraldaki tutardan yüksek (zam). */
            'raised' => $raised === null ? null : ['amount' => $decimal($raised['minor']), 'date' => $raised['date'], 'yearly_extra' => $decimal($raised['yearly_extra'])],
        ];
    }
}
