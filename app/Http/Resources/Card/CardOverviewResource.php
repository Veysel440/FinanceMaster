<?php

namespace App\Http\Resources\Card;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tutarlar alt birim tam sayıdır (kuruş).
 *
 * @property array<string, mixed> $resource
 */
class CardOverviewResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            'account_id' => (int) $r['account_id'],
            'name' => (string) $r['name'],
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => (string) $r['currency'],
            /** Kartın toplam borcu (negatif bakiye); borç yoksa 0. */
            'debt_minor' => (int) $r['debt_minor'],
            /** Borcun, son ekstreden önceki dönemlerden ödenmeden kalan kısmı. */
            'carried_over_minor' => (int) $r['carried_over_minor'],
            /** Son ekstreden eski ve vadesi geçmiş borç var mı? */
            'past_due' => (bool) $r['past_due'],
            /** Henüz ekstreye düşmemiş taksitlerin toplamı. */
            'pending_installments_minor' => (int) $r['pending_installments_minor'],
            /** @var int|null */
            'limit_minor' => $r['limit_minor'],
            /**
             * Limit − borç − bekleyen taksitler; limit girilmemişse null.
             *
             * @var int|null
             */
            'available_minor' => $r['available_minor'],
            /** @var int|null */
            'statement_day' => $r['statement_day'],
            /** @var int|null */
            'payment_due_days' => $r['payment_due_days'],
            /**
             * Kesilmiş son ekstre; kesim günü girilmemişse null.
             *
             * @var array{closing_on: string, due_on: string, days_left: int, amount_minor: int, paid_minor: int, remaining_minor: int}|null
             */
            'last_statement' => $r['last_statement'],
            /**
             * Açık dönem; kesim günü girilmemişse null.
             *
             * @var array{start_on: string, closing_on: string, due_on: string, spent_minor: int, upcoming_installments_minor: int}|null
             */
            'current_period' => $r['current_period'],
            'active_plans' => (int) $r['active_plans'],
            /**
             * Önümüzdeki 12 ayda bu karta düşecek taksitler (ay: "2027-01").
             *
             * @var list<array{month: string, amount_minor: int}>
             */
            'schedule' => $r['schedule'],
        ];
    }
}
