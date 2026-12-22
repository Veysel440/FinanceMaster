<?php

namespace App\Http\Resources\NetWorth;

use App\Http\Resources\Planning\Money;
use App\Models\NetWorthItem;
use App\Models\NetWorthValue;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NetWorthItem */
class NetWorthItemResource extends JsonResource
{
    public function toArray($request)
    {
        $c = $this->currency;

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            /** @var 'home'|'vehicle'|'investment'|'other_asset'|'loan'|'other_debt' */
            'kind' => $this->kind->value,
            'is_debt' => $this->kind->isDebt(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** Yazılmış son değer, kalemin biriminde; borçta da artıdır. */
            'amount' => Money::decimal((int) $this->latestValue?->amount_minor, $c),
            /** Son değerin günü. */
            'valued_on' => $this->latestValue?->valued_on->format('Y-m-d'),
            /** Satıldığı ya da bittiği gün; o günden sonra toplama girmez. İzleniyorsa null. */
            'closed_on' => $this->closed_on?->format('Y-m-d'),
            /** Bütün değerler, eskiden yeniye; listede gelmez. */
            'values' => $this->whenLoaded('values', fn () => NetWorthValueResource::collection($this->values->map(fn (NetWorthValue $v) => [
                'id' => $v->id, 'valued_on' => $v->valued_on->toDateString(), 'amount_minor' => $v->amount_minor, 'currency' => $c,
            ]))),
        ];
    }
}
