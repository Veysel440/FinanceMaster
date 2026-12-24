<?php

namespace App\Http\Resources\Recurring;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Abonelik merkezi özeti (SubscriptionCenter::build).
 *
 * @property array<string, mixed> $resource
 */
class SubscriptionSummaryResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $alternatives = [];
        foreach ($r['items'] as $item) {
            $other = $item['rule']->detail?->alternativeYearly();
            if ($other !== null) {
                $alternatives[] = ['rule_id' => (int) $item['rule']->id, 'yearly' => Money::decimal($item['yearly'], $item['rule']->currency), 'alternative_yearly' => Money::decimal($other, $item['rule']->currency), 'difference' => Money::decimal($item['yearly'] - $other, $item['rule']->currency), 'currency' => $item['rule']->currency];
            }
        }

        return [
            /** @var list<array{currency: string, count: int, monthly: string, yearly: string, income_percent: int|null, unused_yearly: string, cancelled_yearly: string, realised_saving: string, categories: list<array{name: string, yearly: string, percent: int}>}> Birim başına; `cancelled_yearly` beklenen, `realised_saving` gerçekleşen tasarruftur. */
            'totals' => array_map(fn (string $c, array $t) => [
                'currency' => $c, 'count' => $t['count'], 'monthly' => Money::decimal($t['monthly'], $c), 'yearly' => Money::decimal($t['yearly'], $c), 'income_percent' => $t['income_percent'],
                'unused_yearly' => Money::decimal($t['unused_yearly'], $c), 'cancelled_yearly' => Money::decimal($t['cancelled_yearly'], $c), 'realised_saving' => Money::decimal($t['realised'], $c),
                'categories' => array_map(fn (array $k) => ['name' => $k['name'], 'yearly' => Money::decimal($k['yearly'], $c), 'percent' => $k['percent']], $t['categories']),
            ], array_keys($r['totals']), $r['totals']),
            /** @var list<array{rule_id: int, date: string, amount: string, currency: string, estimated: bool}> Önümüzdeki 30 gün. */
            'renewals' => array_map(fn (array $n) => ['rule_id' => (int) $n['rule']->id, 'date' => $n['date'], 'amount' => $n['rule']->amount->toDecimal(), 'currency' => $n['rule']->currency, 'estimated' => (bool) $n['rule']->amount_varies], $r['renewals']),
            /** Kullanıcının işaretlediği abonelikler. */
            'details' => SubscriptionDetailResource::collection(collect($r['items'])->pluck('rule')->filter(fn ($rule) => $rule->detail !== null)->values()),
            /** @var list<array{rule_id: int, yearly: string, alternative_yearly: string, difference: string, currency: string}> Artı fark, yazılan fiyatın daha ucuz olduğunu gösterir. */
            'alternatives' => $alternatives,
            /** @var list<array{rule_id: int, cancelled_on: string, expected_yearly: string, realised_saving: string, currency: string, later_charges: list<array{transaction_id: int, date: string, amount: string}>}> */
            'cancelled' => array_map(fn (array $c) => [
                'rule_id' => (int) $c['rule']->id, 'cancelled_on' => $c['detail']->cancelled_on->toDateString(), 'expected_yearly' => Money::decimal($c['yearly'], $c['rule']->currency), 'realised_saving' => Money::decimal($c['realised'], $c['rule']->currency), 'currency' => $c['rule']->currency,
                'later_charges' => array_map(fn (array $x) => ['transaction_id' => $x['id'], 'date' => $x['date'], 'amount' => Money::decimal($x['minor'], $c['rule']->currency)], $c['charges']),
            ], $r['cancelled']),
            /** @var list<array{rule_id: int, due_on: string, transaction_id: int, date: string, amount: string, currency: string}> Bekleyen faturayla aynı görünen elle yazılmış giderler; onay ister. */
            'matches' => array_map(fn (array $m) => ['rule_id' => (int) $m['rule']->id, 'due_on' => $m['due_on'], 'transaction_id' => (int) $m['transaction']->id, 'date' => $m['transaction']->date->toDateString(), 'amount' => $m['transaction']->amount->toDecimal(), 'currency' => $m['transaction']->currency], $r['matches']),
        ];
    }
}
