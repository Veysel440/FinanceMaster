<?php

namespace App\Http\Resources\Project;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Projenin bir para birimindeki dökümü. Tutarlar nettir (gider eksi iade).
 *
 * @property array{currency: string, categories: list<array{id: int, name: string, minor: int}>, days: int|null, daily: int|null, months: list<array{month: string, minor: int}>, averaged: int, monthly: int|null} $resource
 */
class ProjectReportResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $c = $r['currency'];

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** @var list<array{category_id: int, category: string, amount: string}> */
            'categories' => array_map(fn (array $row) => ['category_id' => $row['id'], 'category' => $row['name'], 'amount' => Money::decimal($row['minor'], $c)], $r['categories']),
            /**
             * Süreli projede bugüne kadar geçen gün; başlangıcı yoksa null.
             *
             * @var int|null
             */
            'days' => $r['days'],
            /** @var string|null */
            'daily_average' => $r['daily'] === null ? null : Money::decimal($r['daily'], $c),
            /**
             * Süren projede son en çok 12 ay ("2026-12").
             *
             * @var list<array{month: string, amount: string}>
             */
            'months' => array_map(fn (array $m) => ['month' => $m['month'], 'amount' => Money::decimal($m['minor'], $c)], $r['months']),
            /** Ortalamaya giren bitmiş ay sayısı. */
            'averaged_months' => (int) $r['averaged'],
            /**
             * Süren projede bitmiş ayların ortalaması; henüz bitmiş ay yoksa null.
             *
             * @var string|null
             */
            'monthly_average' => $r['monthly'] === null ? null : Money::decimal($r['monthly'], $c),
        ];
    }
}
