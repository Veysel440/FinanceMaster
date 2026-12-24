<?php

namespace App\Http\Resources\Health;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Finansal sağlık puanı ve bileşenleri.
 *
 * @property array<string, mixed> $resource
 */
class FinancialHealthResource extends JsonResource
{
    /** Para tutarı olan ayrıntılar; diğerleri sayı ya da yüzdedir. */
    private const AMOUNTS = ['income', 'out', 'payments', 'fund', 'left'];

    public function toArray($request)
    {
        $r = $this->resource;
        $components = [];
        foreach ($r['components'] as $key => $c) {
            $figures = [];
            foreach ($c['figures'] as $name => $value) {
                $figures[] = ['name' => $name, 'value' => in_array($name, self::AMOUNTS, true) ? Money::decimal($value, $r['currency']) : (string) $value];
            }
            $components[] = [
                /** @var 'cash_flow'|'debt_load'|'emergency_fund'|'savings_rate'|'budget_discipline'|'payment_regularity' */
                'key' => (string) $key,
                'weight' => (int) $c['weight'],
                /** @var int|null 0–100; veri yoksa null. */
                'score' => $c['score'],
                /** @var 'no_records'|'no_income'|'no_expense_class'|'no_budget'|'few_payments'|null Neden hesaplanamadı. */
                'missing_reason' => $c['reason'],
                /** @var list<array{name: string, value: string}> Puanın dayandığı sayılar. */
                'figures' => $figures,
            ];
        }

        return [
            /** Puanlama kuralının sürümü; farklı sürümler karşılaştırılmaz. */
            'version' => (int) $r['version'],
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $r['currency'],
            /** @var int|null 0–100; veri yetersizse null. */
            'score' => $r['score'],
            /** Hesaplanabilen bileşenlerin ağırlık toplamı (%). */
            'coverage_percent' => (int) $r['coverage'],
            /** Gelir düzensizse aylar tek tek değil, uzun dönemin toplamı değerlendirilir. */
            'irregular_income' => (bool) $r['irregular'],
            /** Değerlendirilen kayıtlı tam ay sayısı. */
            'months' => (int) $r['months'],
            /** @var int|null Altı ay önceki kayda göre fark. */
            'change_6_months' => $r['changes'][6],
            /** @var int|null */
            'change_12_months' => $r['changes'][12],
            'components' => $components,
            /** @var list<string> Güçlü bileşenler. */
            'strengths' => $r['strengths'],
            /** @var list<string> Riskli bileşenler. */
            'risks' => $r['risks'],
            /** @var list<string> Puana en çok katacak bileşenler, sırayla. */
            'suggestions' => $r['suggestions'],
        ];
    }
}
