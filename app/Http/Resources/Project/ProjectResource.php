<?php

namespace App\Http\Resources\Project;

use App\Http\Resources\Planning\Money;
use App\Models\Project;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Proje ve para birimi başına toplamı (ADR 0066).
 *
 * @property array{project: Project, totals: array<string, array{spent: int, refunded: int, count: int}>, budget: array{currency: string, monthly: bool, budget: int, spent: int, remaining: int, percent: int, upcoming: int, days: int|null, daily: int|null}|null} $resource
 */
class ProjectResource extends JsonResource
{
    public function toArray($request)
    {
        $p = $this->resource['project'];
        $totals = $this->resource['totals'];
        $b = $this->resource['budget'];

        return [
            'id' => (int) $p->id,
            'name' => (string) $p->name,
            /** @var 'limited'|'ongoing' */
            'kind' => $p->kind,
            /** @var 'open'|'finished' */
            'status' => $p->isFinished() ? 'finished' : 'open',
            'starts_on' => $p->starts_on?->format('Y-m-d'),
            'ends_on' => $p->ends_on?->format('Y-m-d'),
            /**
             * Yazılan bütçe: limited projede toplam, ongoing projede aylık. Yoksa null.
             *
             * @var array{amount: string, currency: 'TRY'|'USD'|'EUR'}|null
             */
            'budget' => $p->budget_minor === null ? null : ['amount' => Money::decimal((int) $p->budget_minor, (string) $p->budget_currency), 'currency' => (string) $p->budget_currency],
            /**
             * Bütçenin durumu: proje boyunca ya da bu ay. Bütçesi olmayan ve bitmiş süren projede null.
             * `daily_allowance`: kalandan `upcoming` (henüz yazılmamış düzenli ödemeler) düşülüp kalan güne bölünür;
             * bitiş günü yoksa ya da geçtiyse null.
             *
             * @var array{period: 'project'|'month', spent: string, remaining: string, percent: int, upcoming: string, days_left: int|null, daily_allowance: string|null}|null
             */
            'budget_status' => $b === null ? null : [
                'period' => $b['monthly'] ? 'month' : 'project',
                'spent' => Money::decimal($b['spent'], $b['currency']),
                'remaining' => Money::decimal($b['remaining'], $b['currency']),
                'percent' => $b['percent'],
                'upcoming' => Money::decimal($b['upcoming'], $b['currency']),
                'days_left' => $b['days'],
                'daily_allowance' => $b['daily'] === null ? null : Money::decimal($b['daily'], $b['currency']),
            ],
            /**
             * Gider, iade ve net maliyet; ondalık metin. Para birimleri toplanmaz.
             *
             * @var list<array{currency: 'TRY'|'USD'|'EUR', spent: string, refunded: string, net: string, transactions: int}>
             */
            'totals' => array_map(fn (string $c, array $t) => [
                'currency' => $c,
                'spent' => Money::decimal($t['spent'], $c),
                'refunded' => Money::decimal($t['refunded'], $c),
                'net' => Money::decimal($t['spent'] - $t['refunded'], $c),
                'transactions' => $t['count'],
            ], array_keys($totals), $totals),
        ];
    }
}
