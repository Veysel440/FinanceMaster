<?php

namespace App\Http\Resources\Debt;

use App\Http\Resources\Planning\Money;
use App\Models\Loan;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * "Fazladan ödersem?" (ADR 0043) sonucu: bankadaki plan ve fazladan ödemeli hâli. Tahmindir.
 *
 * @property array{currency: string, base: array{ends_on: CarbonImmutable, interest: int}, plans: array<string, array{ends_on: CarbonImmutable, months_saved: int, interest: int, interest_saved: int, loans: list<array{loan: Loan, ends_on: CarbonImmutable}>}>, best: string} $resource
 */
class LoanPayoffResource extends JsonResource
{
    public function toArray($request)
    {
        ['currency' => $currency, 'base' => $base, 'plans' => $plans, 'best' => $best] = $this->resource;

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $currency,
            /**
             * Fazladan ödeme olmadan: son taksit günü ve kalan faiz.
             *
             * @var array{ends_on: string, interest: string}
             */
            'base' => ['ends_on' => $base['ends_on']->toDateString(), 'interest' => Money::decimal($base['interest'], $currency)],
            /**
             * En az faiz ödeten yol: önce en yüksek faizli (rate) ya da önce en küçük borç (small).
             *
             * @var 'rate'|'small'
             */
            'best' => $best,
            /**
             * Tek kredide yalnızca `rate`. `loans`: krediler bitiş sırasıyla.
             *
             * @var list<array{order: 'rate'|'small', ends_on: string, months_saved: int, interest: string, interest_saved: string, loans: list<array{id: int, name: string, ends_on: string}>}>
             */
            'plans' => array_map(fn (string $order, array $plan) => [
                'order' => $order,
                'ends_on' => $plan['ends_on']->toDateString(),
                'months_saved' => $plan['months_saved'],
                'interest' => Money::decimal($plan['interest'], $currency),
                'interest_saved' => Money::decimal($plan['interest_saved'], $currency),
                'loans' => array_map(fn (array $row) => ['id' => $row['loan']->id, 'name' => $row['loan']->name, 'ends_on' => $row['ends_on']->toDateString()], $plan['loans']),
            ], array_keys($plans), $plans),
        ];
    }
}
