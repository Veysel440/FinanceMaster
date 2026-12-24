<?php

namespace App\Http\Resources\Planning;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tahmin döneminde bir kartın bir son ödeme günü.
 *
 * @property array{date: string, account_id: int, title: string, amount_minor: int, estimated: bool, currency: string} $resource
 */
class ForecastCardPaymentResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            'date' => (string) $r['date'],
            'account_id' => (int) $r['account_id'],
            /** Kartın adı. */
            'title' => (string) $r['title'],
            /** Hesaptan çıkacak tutar; karttaki fazla ödeme düşülmüştür. */
            'amount' => Money::decimal($r['amount_minor'], $r['currency']),
            /** Ekstre henüz kesilmedi ya da kartın kesim günü bilinmiyor. */
            'estimated' => (bool) $r['estimated'],
        ];
    }
}
