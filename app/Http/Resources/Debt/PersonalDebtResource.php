<?php

namespace App\Http\Resources\Debt;

use App\Http\Resources\Planning\Money;
use App\Models\PersonalDebt;
use App\Models\PersonalDebtPayment;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kişiyle borç ya da alacak (ADR 0043). Tutarlar borcun para birimindedir.
 *
 * @mixin PersonalDebt
 */
class PersonalDebtResource extends JsonResource
{
    public function toArray($request)
    {
        $c = (string) $this->currency;
        $left = $this->remaining();

        return [
            'id' => (int) $this->id,
            'person' => (string) $this->person,
            /** @var 'lent'|'borrowed' */
            'direction' => $this->direction,
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** Ondalık metin ("5000.00"). */
            'amount' => Money::decimal($this->amount_minor, $c),
            'paid' => Money::decimal($this->amount_minor - $left, $c),
            'remaining' => Money::decimal($left, $c),
            /** @var 'open'|'settled' */
            'status' => $left > 0 ? 'open' : 'settled',
            'opened_on' => $this->opened_on->format('Y-m-d'),
            'due_on' => $this->due_on?->format('Y-m-d'),
            /** @var string|null */
            'note' => $this->note,
            /**
             * Para bir hesaptan çıktıysa ya da hesaba girdiyse transferi.
             *
             * @var int|null
             */
            'transfer_id' => $this->transfer_id,
            /** Geri ödemeler, eskiden yeniye. */
            'payments' => PersonalDebtPaymentResource::collection(
                $this->payments->map(fn (PersonalDebtPayment $p) => ['payment' => $p, 'currency' => $c]),
            ),
        ];
    }
}
