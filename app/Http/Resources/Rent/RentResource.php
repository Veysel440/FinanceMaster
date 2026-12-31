<?php

namespace App\Http\Resources\Rent;

use App\Domain\Market\DecimalText;
use App\Domain\Rent\RentCap;
use App\Http\Resources\Planning\Money;
use App\Services\Rents\Rents;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kira, yenilemesi ve denenen tutar (ADR 0085, 0088). Tutarlar TL, oranlar yüzdedir ("31.13").
 *
 * @phpstan-import-type Item from Rents
 *
 * @property Item $resource
 */
class RentResource extends JsonResource
{
    public function toArray($request)
    {
        $i = $this->resource;
        ['rent' => $rent, 'rule' => $rule] = $i;
        $money = fn (?int $minor): ?string => $minor === null ? null : Money::decimal($minor, 'TRY');
        $percent = fn (?int $basisPoints): ?string => $basisPoints === null ? null : DecimalText::fromScaled($basisPoints, 2);

        return [
            'id' => (int) $rent->id,
            'recurring_rule_id' => (int) $rule->id,
            'name' => (string) ($rule->description ?: $rule->category?->name),
            /** true: kullanıcı kiracı, false: ev sahibi. */
            'tenant' => $i['tenant'],
            'started_on' => $rent->started_on->toDateString(),
            /**
             * Düzenli ödeme artık TL değilse null: dövizli kirada tavan hesaplanmaz.
             *
             * `past`: yenileme geçti ya da yeni kira onaylandı; `current` yenilemeden önceki kiradır.
             * `next_on`: yalnızca yenileme geçtiyse, sıradaki. `court`: beş yıl doluyor, hâkim emsale de bakabilir.
             * `rate_kind`: resmî, elle yazılan, son açıklanan orana göre tahmin ya da yok. `rate_month`: kullanılan ay,
             * `needed_month`: bu yenilemenin beklediği ay ("2026-12").
             *
             * @var array{date: string, past: bool, next_on: string|null, years: int, court: bool, notice_by: string|null, current: string, rate: string|null, rate_kind: 'official'|'typed'|'estimate'|'none', rate_month: string, needed_month: string, cap: string|null, max_increase: string|null}|null
             */
            'renewal' => $rule->currency !== 'TRY' ? null : [
                'date' => $i['renews_on']->toDateString(),
                'past' => $i['renewed'] || $rent->isRaisedFor($i['renews_on']),
                'next_on' => $i['renewed'] ? $i['next_on']->toDateString() : null,
                'years' => $i['years'],
                'court' => $i['years'] >= RentCap::COURT_YEARS,
                'notice_by' => $i['notice_by']?->toDateString(),
                'current' => $money($i['current']),
                'rate' => $percent($i['rate']),
                'rate_kind' => $i['rate_kind'],
                'rate_month' => $i['rate_month'],
                'needed_month' => $i['renews_on']->startOfMonth()->subMonth()->format('Y-m'),
                'cap' => $money($i['cap']),
                'max_increase' => $i['cap'] === null ? null : $money($i['cap'] - $i['current']),
            ],
            /**
             * İstenen ya da yenilemeden sonra ödenen yeni kira; yoksa null.
             *
             * `over`: tavanı aşan kısım, aşmıyorsa "0.00", tavan bilinmiyorsa null. `state`: düzenli ödeme bu tutarda,
             * onayla geçilebilir (`from`: ilk ödeme), eski dönemin ödemesi bekleniyor (`wait_for`) ya da geçilemez.
             *
             * @var array{amount: string, change: string, yearly: string, over: string|null, state: 'in_use'|'ready'|'waiting'|'unavailable', from: string|null, wait_for: string|null}|null
             */
            'asked' => $rule->currency !== 'TRY' || $i['asked'] === null ? null : [
                'amount' => $money($i['asked']),
                'change' => $percent($i['raise']),
                'yearly' => $money($i['yearly']),
                'over' => $i['over'] === null ? null : $money(max(0, $i['over'])),
                'state' => match (true) {
                    $i['asked'] === $rule->amount->minor => 'in_use',
                    $i['can_raise'] => 'ready',
                    $i['wait_for'] !== null => 'waiting',
                    default => 'unavailable',
                },
                'from' => $rule->next_run_on?->toDateString(),
                'wait_for' => $i['wait_for']?->toDateString(),
            ],
        ];
    }
}
