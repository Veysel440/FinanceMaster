<?php

namespace App\Http\Resources\Card;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Denemenin bir taksit seçeneği.
 *
 * @property array{count: int, total: int, monthly: int, first: int, peak: array{month: string, minor: int}, ends_on: string, verdict: 'ok'|'tight'|'short'|'limit', lowest: array{date: string, minor: int}, first_negative: string|null, currency: string} $resource
 */
class InstallmentTrialOptionResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $c = $r['currency'];

        return [
            /** 1: tek çekim (peşin fiyat verildiyse o tutarla). */
            'installment_count' => (int) $r['count'],
            'total' => Money::decimal($r['total'], $c),
            /** İlk taksit (bölünemeyen kuruşlar buna eklenir). */
            'first_installment' => Money::decimal($r['first'], $c),
            'installment' => Money::decimal($r['monthly'], $c),
            /**
             * Kart taksitlerinin en yüksek olduğu ay, süren planlar dahil.
             *
             * @var array{month: string, amount: string}
             */
            'peak' => ['month' => $r['peak']['month'], 'amount' => Money::decimal($r['peak']['minor'], $c)],
            /** Son taksitin günü. */
            'ends_on' => (string) $r['ends_on'],
            /**
             * ok: bakiye eksiye düşmez; tight: yalnızca kötümser tahminde düşer;
             * short: beklenen bakiye eksiye düşer; limit: kart limitine sığmaz.
             *
             * @var 'ok'|'tight'|'short'|'limit'
             */
            'verdict' => $r['verdict'],
            /**
             * Önümüzdeki 12 ayda beklenen bakiyenin en düşük olduğu gün.
             *
             * @var array{date: string, balance: string}
             */
            'lowest' => ['date' => $r['lowest']['date'], 'balance' => Money::decimal($r['lowest']['minor'], $c)],
            /** @var string|null */
            'first_negative_on' => $r['first_negative'],
        ];
    }
}
