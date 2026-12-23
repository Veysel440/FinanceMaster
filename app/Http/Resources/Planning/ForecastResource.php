<?php

namespace App\Http\Resources\Planning;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bir para biriminin nakit akışı tahmini.
 *
 * @property array{currency: string, has_account: bool, history_months: int, start_minor: int, planned_income_minor: int, planned_expense_minor: int, expected_expense_minor: int, daily_variable_minor: array{low: int, expected: int, high: int}, end_minor: array{low: int, expected: int, high: int}, lowest: array{date: string, minor: int}, points: list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>, items: list<array{date: string, source: string, ref_id: int, rule_id: int|null, title: string, type: string, amount_minor: int}>} $resource
 */
class ForecastResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $c = $r['currency'];
        $m = fn (int $minor): string => Money::decimal($minor, $c);

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** Bu birimde açık hesap yoksa `false`: yalnızca borçlar vardır, başlangıç 0'dır. */
            'has_account' => (bool) $r['has_account'],
            /** Günlük harcamanın hesaplandığı, kayıt bulunan ay sayısı (en çok 3). 0 ise günlük harcama bilinmiyor. */
            'history_months' => (int) $r['history_months'],
            /** Bu para birimindeki aktif hesapların bugünkü toplam bakiyesi. */
            'start_balance' => $m($r['start_minor']),
            /** Dönem içinde tekrarlayan kurallar, taksitler ve ileri tarihli işlemlerden beklenen gelir ve gider. */
            'planned_income' => $m($r['planned_income_minor']),
            'planned_expense' => $m($r['planned_expense_minor']),
            /** Planlanan gider ile dönem boyunca beklenen günlük harcamanın toplamı. */
            'expected_expense' => $m($r['expected_expense_minor']),
            /** Kurala bağlı olmayan günlük harcama: kayıt bulunan son 3 ayın en düşük, ortanca ve en yüksek ayından. */
            'daily_variable' => [
                'low' => $m($r['daily_variable_minor']['low']),
                'expected' => $m($r['daily_variable_minor']['expected']),
                'high' => $m($r['daily_variable_minor']['high']),
            ],
            /** Dönem sonu bakiye: kötümser (low), beklenen, iyimser (high). */
            'end_balance' => [
                'low' => $m($r['end_minor']['low']),
                'expected' => $m($r['end_minor']['expected']),
                'high' => $m($r['end_minor']['high']),
            ],
            /** Beklenen bakiyenin en düşük olduğu gün. */
            'lowest' => [
                'date' => (string) $r['lowest']['date'],
                'balance' => $m($r['lowest']['minor']),
            ],
            /** Gün gün bakiye. */
            'points' => ForecastPointResource::collection(array_map(fn (array $p) => [...$p, 'currency' => $c], $r['points'])),
            /** Dönemdeki planlanan kalemler. */
            'items' => ForecastItemResource::collection(array_map(fn (array $i) => [...$i, 'currency' => $c], $r['items'])),
        ];
    }
}
