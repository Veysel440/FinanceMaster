<?php

namespace App\Http\Resources\Card;

use App\Http\Resources\Planning\Money;
use App\Services\Cards\TrackedPayoff;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * İzlenen borçtan çıkış planı (ADR 0084). Tutarlar TL, aylar "2027-01" biçimindedir.
 *
 * @phpstan-import-type Tracked from TrackedPayoff
 *
 * @property Tracked $resource
 */
class TrackedPayoffResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $money = fn (int $minor): string => Money::decimal($minor, 'TRY');

        return [
            /** @var 'TRY' */
            'currency' => 'TRY',
            /**
             * started: ilk ay bitmedi; on_track: borç plandaki kadar ya da az; behind: plandan fazla; done: borç kalmadı.
             *
             * @var 'started'|'on_track'|'behind'|'done'
             */
            'status' => $r['status'],
            'monthly' => $money($r['plan']->monthly_minor),
            /** @var 'rate'|'small' */
            'order' => $r['plan']->sort,
            /** Plandaki kartların bugünkü borcu, bekleyen taksitler dahil. */
            'owed' => $money($r['owed']),
            /** @var string|null Plana göre geçen ay sonunda kalması gereken borç; ilk ay bitmediyse null. */
            'expected' => $r['expected'] === null ? null : $money($r['expected']),
            'behind_by' => $money($r['behind']),
            'planned_end' => $r['planned_end']->format('Y-m'),
            /** @var string|null Bugünkü borçla bittiği ay; tutar artık asgarilere yetmiyorsa ya da borç kalmadıysa null. */
            'current_end' => $r['current_end']?->format('Y-m'),
            /** @var string|null Bugünkü borçla asgarilere yeten en küçük aylık tutar. */
            'least' => $r['least'] === null ? null : $money($r['least']),
            /** Sıradaki ödemenin ayı; bu ayki yapıldıysa sonraki ay. */
            'next_month' => $r['next_month']->format('Y-m'),
            /**
             * Sıradaki ayda karta göre ödeme.
             *
             * @var list<array{id: int, name: string, amount: string}>
             */
            'next_payments' => array_map(fn (array $p) => [...$p, 'amount' => $money($p['amount'])], $r['next']),
        ];
    }
}
