<?php

namespace App\Http\Resources\Debt;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kredinin gelecek taksiti.
 *
 * @property array{number: int, due_on: string, amount_minor: int, principal_minor: int, interest_minor: int, left_minor: int, currency: string} $resource
 */
class LoanInstallmentResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $c = $r['currency'];

        return [
            'number' => (int) $r['number'],
            'due_on' => (string) $r['due_on'],
            /** Taksit: anapara ve faiz payının toplamı. */
            'amount' => Money::decimal($r['amount_minor'], $c),
            'principal' => Money::decimal($r['principal_minor'], $c),
            'interest' => Money::decimal($r['interest_minor'], $c),
            /** Bu taksitten sonra kalan anapara. */
            'remaining' => Money::decimal($r['left_minor'], $c),
        ];
    }
}
