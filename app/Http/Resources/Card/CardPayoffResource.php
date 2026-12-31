<?php

namespace App\Http\Resources\Card;

use App\Domain\Card\CardRules;
use App\Domain\Card\Restructuring;
use App\Domain\Market\DecimalText;
use App\Http\Resources\Planning\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * "Borçtan çıkış planı" (ADR 0084) sonucu. Tahmindir; tutarlar TL, aylar "2027-01" biçimindedir.
 *
 * @property array{monthly: int, start: CarbonImmutable, cards: list<array{id: int, name: string, debt: int, pending: int, ...}>, least: int, minimum: array{months: int, interest: int}, plans: array<string, array{months: int, interest: int, first: array<int, int>, finished: array<int, int>, ...}>, best: string, restructured: array<int, Restructuring>, per_card: list<array{id: int, name: string, terms: array<int, Restructuring>}>} $resource
 */
class CardPayoffResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $money = fn (int $minor): string => Money::decimal($minor, 'TRY');
        $rate = fn (int $basisPoints): string => DecimalText::fromScaled($basisPoints, 2);
        // Borcun bittiği ay: 1 = ilk ödeme ayı.
        $month = fn (int $months): string => $r['start']->addMonths($months - 1)->format('Y-m');
        $terms = fn (array $all): array => array_map(fn (int $months, Restructuring $t) => [
            'months' => $months, 'installment' => $money($t->installment), 'extra' => $money($t->extra), 'fits' => $t->installment <= $r['monthly'],
        ], array_keys($all), $all);
        $names = array_column($r['cards'], 'name', 'id');

        return [
            /** @var 'TRY' */
            'currency' => 'TRY',
            'monthly' => $money($r['monthly']),
            /** Asgari ödemelere yeten en küçük aylık tutar. */
            'least' => $money($r['least']),
            /** İlk ödemenin ayı. */
            'first_month' => $r['start']->format('Y-m'),
            /**
             * Yalnızca asgari ödenirse: borcun bittiği ay, faiz ve vergi.
             *
             * @var array{ends_in: string, interest: string}
             */
            'minimum' => ['ends_in' => $month($r['minimum']['months']), 'interest' => $money($r['minimum']['interest'])],
            /**
             * En az faiz ödeten yol: önce en yüksek faizli kart (rate) ya da önce en küçük borç (small).
             *
             * @var 'rate'|'small'
             */
            'best' => $r['best'],
            /**
             * Tutar asgarilere yetmiyorsa boş. İki sıra aynı sonucu veriyorsa yalnızca `rate`. `cards`: bitiş sırasıyla.
             *
             * @var list<array{order: 'rate'|'small', ends_in: string, months_saved: int, interest: string, interest_saved: string, cards: list<array{id: int, name: string, first_payment: string, ends_in: string}>}>
             */
            'plans' => array_map(fn (string $order, array $plan) => [
                'order' => $order,
                'ends_in' => $month($plan['months']),
                'months_saved' => max(0, $r['minimum']['months'] - $plan['months']),
                'interest' => $money($plan['interest']),
                'interest_saved' => $money(max(0, $r['minimum']['interest'] - $plan['interest'])),
                'cards' => array_map(fn (int $id, int $months) => ['id' => $id, 'name' => $names[$id], 'first_payment' => $money($plan['first'][$id]), 'ends_in' => $month($months)], array_keys($plan['finished']), $plan['finished']),
            ], array_keys($r['plans']), $r['plans']),
            /**
             * İzin verilen en yüksek aylık faiz, yüzde: borç 40.000 TL'nin altında, 200.000 TL'ye kadar, üstünde.
             *
             * @var array{low: string, mid: string, high: string}
             */
            'rate_caps' => ['low' => $rate(CardRules::maxRate(0)), 'mid' => $rate(CardRules::maxRate(40_000_00)), 'high' => $rate(CardRules::maxRate(PHP_INT_MAX))],
            /**
             * Borç yapılandırılırsa: son başvuru günü, en yüksek aylık faiz, bölünecek borç (bekleyen taksitlerle) ve vadeler.
             * `fits`: taksit aylık tutara sığar. `cards`: birden çok kartta kart kart. Başvuru süresi bittiyse null.
             *
             * @var array{until: string, rate: string, debt: string, terms: list<array{months: int, installment: string, extra: string, fits: bool}>, cards: list<array{id: int, name: string, terms: list<array{months: int, installment: string, extra: string, fits: bool}>}>}|null
             */
            'restructuring' => $r['restructured'] === [] ? null : [
                'until' => Restructuring::LAST_DAY,
                'rate' => $rate(Restructuring::RATE),
                'debt' => $money(array_sum(array_column($r['cards'], 'debt')) + array_sum(array_column($r['cards'], 'pending'))),
                'terms' => $terms($r['restructured']),
                'cards' => array_map(fn (array $c) => ['id' => $c['id'], 'name' => $c['name'], 'terms' => $terms($c['terms'])], $r['per_card']),
            ],
        ];
    }
}
