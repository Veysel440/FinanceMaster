<?php

namespace App\Http\Resources\Planning;

use App\View\ForecastChart;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bir para biriminin nakit akışı tahmini.
 *
 * @property array{currency: string, has_account: bool, history_months: int, start_minor: int, planned_income_minor: int, planned_expense_minor: int, expected_expense_minor: int, daily_variable_minor: array{low: int, expected: int, high: int}, end_minor: array{low: int, expected: int, high: int}, lowest: array{date: string, minor: int}, points: list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>, items: list<array{date: string, source: string, ref_id: int, rule_id: int|null, title: string, type: string, amount_minor: int, on_card: bool}>, start_cash_minor: int, card_debt_after_minor: int, card_payments: list<array{date: string, account_id: int, title: string, amount_minor: int, estimated: bool}>} $resource
 */
class ForecastResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $c = $r['currency'];
        $m = fn (int $minor): string => Money::decimal($minor, $c);
        $chart = ForecastChart::build($r['points'], $r['card_debt_after_minor']);

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** Bu birimde açık hesap yoksa `false`: yalnızca borçlar vardır, başlangıç 0'dır. */
            'has_account' => (bool) $r['has_account'],
            /** Günlük harcamanın hesaplandığı, kayıt bulunan ay sayısı (en çok 3). 0 ise günlük harcama bilinmiyor. */
            'history_months' => (int) $r['history_months'],
            /** Bu para birimindeki aktif hesapların bugünkü toplam bakiyesi; kart borcu düşülmüştür. */
            'start_balance' => $m($r['start_minor']),
            /** Kart dışındaki hesaplarda bugün olan para. `points` buradan başlar. */
            'start_cash' => $m($r['start_cash_minor']),
            /** Bugünkü kart borcu; kartlardaki fazla ödeme düşülmüştür. */
            'card_debt' => $m($r['start_cash_minor'] - $r['start_minor']),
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
            /** Dönem sonunda hesaplardaki para: kötümser (low), beklenen, iyimser (high). */
            'end_balance' => [
                'low' => $m($r['end_minor']['low']),
                'expected' => $m($r['end_minor']['expected']),
                'high' => $m($r['end_minor']['high']),
                /** Beklenen bakiye, sonraya kalan kart borcu da düşülünce. */
                'after_cards' => $m($r['end_minor']['expected'] - $r['card_debt_after_minor']),
            ],
            /** Dönemden sonraya kalan kart borcu; karttaki fazla ödeme eksi yazılır. `end_balance`'tan düşülünce borçsuz bakiye kalır. */
            'card_debt_after' => $m($r['card_debt_after_minor']),
            /** Beklenen bakiyenin en düşük olduğu gün. */
            'lowest' => [
                'date' => (string) $r['lowest']['date'],
                'balance' => $m($r['lowest']['minor']),
            ],
            /** Beklenen bakiyenin ilk kez eksiye indiği gün; hiç inmiyorsa null. */
            'first_negative_on' => $chart['firstNegative'],
            /** Bugün planın dışında harcanabilecek en büyük tutar: kötümser bakiye dönem boyunca eksiye inmez. Pay yoksa "0.00". */
            'safe_to_spend' => $m($chart['safe']),
            /** Gün gün hesaplardaki para. Kart harcaması yapıldığı gün değil, ekstrenin son ödeme gününde düşer. */
            'points' => ForecastPointResource::collection(array_map(fn (array $p) => [...$p, 'currency' => $c], $r['points'])),
            /** Dönemdeki planlanan kalemler. */
            'items' => ForecastItemResource::collection(array_map(fn (array $i) => [...$i, 'currency' => $c], $r['items'])),
            /** Dönemdeki kart ödemeleri; `points` bunları düşer. */
            'card_payments' => ForecastCardPaymentResource::collection(array_map(fn (array $p) => [...$p, 'currency' => $c], $r['card_payments'])),
        ];
    }
}
