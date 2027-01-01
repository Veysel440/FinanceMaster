<?php

namespace App\Http\Resources\Planning;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tahmin dönemindeki planlanan kalem: tekrarlayan kuralın bir tekrarı, kredi
 * kartı ya da kredi taksiti, geri ödenecek elden borç, para gününde verilecek.
 *
 * @property array{date: string, source: string, ref_id: int, rule_id: int|null, title: string, type: string, amount_minor: int, currency: string, on_card: bool} $resource
 */
class ForecastItemResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            'date' => (string) $r['date'],
            /** @var 'recurring'|'installment'|'loan'|'debt'|'circle'|'transaction' */
            'source' => $r['source'],
            /** Kural, taksit planı, kredi, kişi borcu ya da gün kimliği. */
            'ref_id' => (int) $r['ref_id'],
            /**
             * Yalnızca tekrarlayan kuralda dolu (eski istemciler için).
             *
             * @var int|null
             */
            'rule_id' => $r['rule_id'] === null ? null : (int) $r['rule_id'],
            'title' => (string) $r['title'],
            /** @var 'income'|'expense' */
            'type' => $r['type'],
            'amount' => Money::decimal($r['amount_minor'], $r['currency']),
            /** Karttan yapılır: para bu gün değil, `card_payments` içindeki ödemeyle çıkar. */
            'on_card' => (bool) $r['on_card'],
        ];
    }
}
