<?php

namespace App\Services\Insights;

use App\Models\RecurringRule;
use Carbon\CarbonImmutable;

/**
 * Düzenli işlemlerin ileriye bakışı, para birimi başına:
 *
 * - thisMonth / nextMonth: o ay yazılacak tekrarların gerçek toplamı. Ortalama
 *   değil, kuralın takviminden tek tek tarih çıkarılır (iki haftada bir ödenen
 *   bir şey bir ay iki, öbür ay üç kez düşer). Bu ay için henüz yazılmamış
 *   tekrarlar sayılır; yazılanlar zaten işlem listesinde.
 * - monthly: süresiz düşünüldüğünde aylık ortalama yük (haftalık × 52 ÷ 12 ÷
 *   aralık…). Kural başına aşağı yuvarlanır; ekranda "≈" ile gösterilir.
 *
 * Durdurulmuş ve bitmiş kurallar hesaba girmez. Hepsi tam sayı (kuruş).
 */
final class RecurringOutlook
{
    /**
     * @param  iterable<RecurringRule>  $rules
     * @return array<string, array{thisMonth: array{income: int, expense: int, count: int}, nextMonth: array{income: int, expense: int, count: int}, monthly: array{income: int, expense: int}}>
     */
    public static function of(iterable $rules, CarbonImmutable $today): array
    {
        $nextStart = $today->startOfMonth()->addMonth();
        $nextEnd = $nextStart->endOfMonth()->startOfDay();
        $out = [];

        foreach ($rules as $rule) {
            if ($rule->isPaused() || $rule->next_run_on === null) {
                continue;
            }
            $cur = $rule->amount->currency->value;
            $amount = $rule->amount->minor;
            $type = $rule->type === 'income' ? 'income' : 'expense';
            $out[$cur] ??= [
                'thisMonth' => ['income' => 0, 'expense' => 0, 'count' => 0],
                'nextMonth' => ['income' => 0, 'expense' => 0, 'count' => 0],
                'monthly' => ['income' => 0, 'expense' => 0],
            ];

            // Haftalık kural iki ayda en çok ~10 tekrar verir; sınır güvenlik içindir.
            foreach ($rule->pendingOccurrencesUntil($nextEnd, 64) as $date) {
                $slot = $date->lessThan($nextStart) ? 'thisMonth' : 'nextMonth';
                $out[$cur][$slot][$type] += $amount;
                $out[$cur][$slot]['count']++;
            }

            $out[$cur]['monthly'][$type] += intdiv(self::yearly($rule, $amount), 12);
        }
        ksort($out);

        return $out;
    }

    /** Tutarın kuralın sıklığıyla yıllık karşılığı (aşağı yuvarlanır). */
    public static function yearly(RecurringRule $rule, int $amount): int
    {
        return intdiv($amount * (['weekly' => 52, 'yearly' => 1][$rule->frequency] ?? 12), max(1, (int) $rule->interval));
    }
}
