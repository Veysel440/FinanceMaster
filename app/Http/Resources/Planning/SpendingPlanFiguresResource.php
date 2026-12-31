<?php

namespace App\Http\Resources\Planning;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Hesaplanmış harcama planı; tutarlar ondalık metindir.
 *
 * @property array<string, mixed> $resource
 */
class SpendingPlanFiguresResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $m = fn (int $minor): string => Money::decimal($minor, $r['currency']);

        return [
            /** @var 'date'|'rule'|'detected'|'period' */
            'source' => $r['source'],
            /** @var string|null Sonraki gelir günü; sabit sürede null. */
            'payday' => $r['payday']?->toDateString(),
            'from' => $r['start']->toDateString(),
            /** Planın son günü: gelir gününden önceki gün. */
            'to' => $r['end']->toDateString(),
            'days_left' => (int) $r['days'],
            /** Harcama hesaplarındaki bugünkü para (kart limiti sayılmaz). */
            'cash' => $m($r['cash_minor']),
            'expected_income' => $m($r['income_minor']),
            /** Dönemdeki ödemeler; `estimated_bills` tutarı kesinleşmemiş faturalardır. */
            'payments' => [
                'bills' => $m($r['payments']['bills']),
                'estimated_bills' => $m($r['payments']['estimated']),
                'loans' => $m($r['payments']['loans']),
                'cards' => $m($r['payments']['cards']),
                'debts' => $m($r['payments']['debts']),
                'other' => $m($r['payments']['other']),
            ],
            /** Kart ödemeleri izlenen borçtan çıkış planındaki tutarla mı sayıldı? */
            'card_plan' => (bool) $r['card_plan'],
            'planned_savings' => $m($r['savings_minor']),
            'reserve' => $m($r['reserve_minor']),
            /** Serbest tutar: para + gelir − ödemeler − birikim − güvenlik payı. Eksi olabilir. */
            'free' => $m($r['free_minor']),
            /** Dönem boyunca her gün harcanabilecek tutar; hiçbir gün güvenlik payının altına inilmez. */
            'daily_limit' => $m($r['daily_minor']),
            'weekly_limit' => $m($r['weekly_minor']),
            /** @var string|null Limiti dönem sonundan önce belirleyen ödeme günü. */
            'limited_by' => $r['limited_by'],
            /** @var string|null Alışılmış harcama sürerken bugün bir kereliğine eklenebilecek tutar; geçmiş yoksa null. */
            'extra_today' => $r['extra_minor'] === null ? null : $m($r['extra_minor']),
            /** @var string|null Son aylardaki günlük harcama; geçmiş yoksa null. */
            'usual_daily' => $r['usual_daily_minor'] === null ? null : $m($r['usual_daily_minor']),
            'spent_today' => $m($r['today_spent_minor']),
            /** Alışılmış harcama sürerse beklenen en düşük bakiye. */
            'lowest' => ['date' => (string) $r['lowest']['date'], 'balance' => $m($r['lowest']['minor'])],
            /** @var string|null Bakiyenin güvenlik payının altına indiği ilk gün. */
            'critical_on' => $r['critical_on'],
            'estimated_bill_count' => (int) $r['estimated_count'],
            'history_months' => (int) $r['history_months'],
            'reliability' => [
                /** @var 'high'|'medium'|'low' */
                'level' => $r['reliability']['level'],
                /** @var list<'no_history'|'short_history'|'payday_guess'|'estimated_bills'|'card_day'> */
                'reasons' => $r['reliability']['reasons'],
            ],
            'items' => SpendingPlanItemResource::collection(array_map(fn (array $i) => [...$i, 'currency' => $r['currency']], $r['items'])),
        ];
    }
}
