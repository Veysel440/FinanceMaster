<?php

namespace App\Http\Resources\Planning;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Plandaki tek hareket.
 *
 * @property array{kind: string, date: string, title: string, type: string, amount_minor: int, estimated: bool, ref_id: int|null, currency: string} $resource
 */
class SpendingPlanItemResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            'date' => $r['date'],
            /** @var 'income'|'bill'|'estimated'|'loan'|'card'|'debt'|'saving'|'other' */
            'kind' => $r['kind'],
            'title' => $r['title'],
            /** @var 'income'|'expense' */
            'type' => $r['type'],
            'amount' => Money::decimal($r['amount_minor'], $r['currency']),
            /** Tutar kesinleşmedi. */
            'estimated' => (bool) $r['estimated'],
            /** @var int|null */
            'ref_id' => $r['ref_id'],
        ];
    }
}
