<?php

namespace App\Http\Resources\Debt;

use App\Http\Resources\Planning\Money;
use App\Models\LoanPayment;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Krediye yazılmış ödeme: anapara payı transfer, faiz payı giderdir.
 *
 * @property array{payment: LoanPayment, currency: string} $resource
 */
class LoanPaymentResource extends JsonResource
{
    public function toArray($request)
    {
        $p = $this->resource['payment'];
        $c = $this->resource['currency'];

        return [
            'id' => (int) $p->id,
            /**
             * Taksit numarası; ara ödeme ve erken kapamada null.
             *
             * @var int|null
             */
            'number' => $p->number,
            'paid_on' => $p->paid_on->format('Y-m-d'),
            'amount' => Money::decimal($p->principal_minor + $p->interest_minor, $c),
            'principal' => Money::decimal($p->principal_minor, $c),
            'interest' => Money::decimal($p->interest_minor, $c),
            /**
             * Kredi eklenmeden önce ödenmiş taksitte null: hesaba dokunulmamıştır.
             *
             * @var int|null
             */
            'transfer_id' => $p->transfer_id,
            /** @var int|null */
            'transaction_id' => $p->transaction_id,
        ];
    }
}
