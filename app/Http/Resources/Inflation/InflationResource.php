<?php

namespace App\Http\Resources\Inflation;

use App\Http\Resources\Planning\Money;
use App\Services\Insights\IncomeThreshold;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kişisel enflasyon profili (ADR 0028). Oranlar yüzde, 2 ondalık; tutarlar
 * kullanıcının ana para biriminde ondalık metin.
 *
 * @property array<string, mixed> $resource
 */
class InflationResource extends JsonResource
{
    /** @param  array<string, mixed>  $resource */
    public function __construct(array $resource, private string $currency)
    {
        parent::__construct($resource);
    }

    public function toArray($request)
    {
        $r = $this->resource;
        $c = $this->currency;
        $with = fn (array $rows) => array_map(fn (array $row) => [...$row, 'currency' => $c], $rows);
        $rate = fn (?array $pair) => $pair === null ? null : ['change' => round((float) $pair['change'], 2), 'annualized' => round((float) $pair['annualized'], 2)];
        $purchasing = $r['purchasing'] ?? null;
        $plans = $r['plans'] ?? null;
        $threshold = IncomeThreshold::of($r);

        return [
            /**
             * no_data: resmî TÜFE yüklenmedi. insufficient: en az 3 ayda gider yok,
             * yalnızca resmî oran ve plan gelir. ok: tam profil.
             *
             * @var 'no_data'|'insufficient'|'ok'
             */
            'status' => (string) $r['status'],
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** Pencerenin son ayı (genel TÜFE'nin son ayı), "2026-11". */
            'period' => isset($r['period']) ? (string) $r['period'] : null,
            /** Pencerenin ilk ayı. */
            'from' => isset($r['from']) ? (string) $r['from'] : null,
            /** Penceredeki ay sayısı (en çok 12). */
            'months' => (int) ($r['months'] ?? 0),
            /** Giderin olduğu ay sayısı (yalnızca insufficient). */
            'expense_months' => isset($r['expense_months']) ? (int) $r['expense_months'] : null,
            /** Pencere boyunca resmî TÜFE değişimi ve yıllığa çevrilmiş hâli, yüzde. */
            'official' => $rate($r['official'] ?? null),
            /** Kullanıcının sepetiyle değişim ve yıllığa çevrilmiş hâli, yüzde. */
            'personal' => $rate($r['personal'] ?? null),
            /** Aylık seyir. */
            'series' => InflationMonthResource::collection($r['series'] ?? []),
            /** Gruplar, katkıya göre büyükten küçüğe. */
            'groups' => InflationGroupResource::collection($with($r['groups'] ?? [])),
            /** Alım gücü. */
            'purchasing' => $purchasing === null ? null : [
                'months' => InflationPurchasingMonthResource::collection($with($purchasing['months'])),
                /** İlk 3 ay ile son 3 ayın gelir ortalaması: nominal ve reel değişim, yüzde. En az 6 ay ve iki uçta gelir gerekir. */
                'income_change' => $purchasing['income_change'] === null ? null : [
                    'nominal' => round((float) $purchasing['income_change']['nominal'], 2),
                    'real' => round((float) $purchasing['income_change']['real'], 2),
                ],
                /** Pencere başındaki 1.000 birimin bugünkü alım gücü. */
                'value_of_1000' => round((float) $purchasing['value_of_1000'], 2),
            ],
            /**
             * Gelir eşiği: ilk 3 ayın ortalama geliri (`base`) kişisel enflasyonla bugün ne kadar etmeli (`needed`),
             * son 3 ayın ortalaması (`current`) ve farkı (`gap`, eksiyse eşiğin altında). En az 6 ay ve iki uçta gelir gerekir.
             *
             * @var array{base: string, needed: string, current: string, gap: string}|null
             */
            'threshold' => $threshold === null ? null : array_map(fn (int $minor) => Money::decimal($minor, $c), $threshold),
            /** Enflasyonlu plan: hedeflerin vadedeki karşılığı ve gelecek ayın bütçe önerileri. */
            'plans' => $plans === null ? null : [
                /** Hesapta kullanılan yıllık enflasyon beklentisi, yüzde. */
                'expected_annual' => round((float) $plans['expected_annual'], 2),
                'goals' => InflationGoalResource::collection($with($plans['goals'])),
                'budgets' => InflationBudgetResource::collection($with($plans['budgets'])),
            ],
        ];
    }
}
