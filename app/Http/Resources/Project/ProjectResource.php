<?php

namespace App\Http\Resources\Project;

use App\Http\Resources\Planning\Money;
use App\Models\Project;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Proje ve para birimi başına toplamı (ADR 0066).
 *
 * @property array{project: Project, totals: array<string, array{spent: int, refunded: int, count: int}>} $resource
 */
class ProjectResource extends JsonResource
{
    public function toArray($request)
    {
        $p = $this->resource['project'];
        $totals = $this->resource['totals'];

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
