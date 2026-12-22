<?php

namespace App\Http\Resources\Reconciliation;

use App\Http\Resources\Planning\Money;
use App\Models\Reconciliation;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Reconciliation */
class ReconciliationResource extends JsonResource
{
    public function toArray($request)
    {
        $c = $this->account->currency;

        return [
            'id' => (int) $this->id,
            'account_id' => (int) $this->account_id,
            /** Bakiyenin ait olduğu gün. */
            'statement_on' => $this->statement_on->format('Y-m-d'),
            /** Bankadaki bakiye, hesabın biriminde; kart borcu ve eksi bakiye negatiftir. */
            'bank_balance' => Money::decimal($this->bank_balance_minor, $c),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** Tamamlanırken yazılan düzeltme; yazılmadıysa "0.00". */
            'adjustment' => Money::decimal((int) $this->adjustment_minor, $c),
            /** ISO 8601; sürüyorsa null. */
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
