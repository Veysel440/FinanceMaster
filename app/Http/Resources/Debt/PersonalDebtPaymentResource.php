<?php

namespace App\Http\Resources\Debt;

use App\Http\Resources\Planning\Money;
use App\Models\PersonalDebtPayment;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kişiyle borcun geri ödemesi.
 *
 * @property array{payment: PersonalDebtPayment, currency: string} $resource
 */
class PersonalDebtPaymentResource extends JsonResource
{
    public function toArray($request)
    {
        $p = $this->resource['payment'];

        return [
            'id' => (int) $p->id,
            'amount' => Money::decimal($p->amount_minor, $this->resource['currency']),
            'paid_on' => $p->paid_on->format('Y-m-d'),
            /**
             * Ödeme bir hesaba yazıldıysa transferi.
             *
             * @var int|null
             */
            'transfer_id' => $p->transfer_id,
        ];
    }
}
