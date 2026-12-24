<?php

namespace App\Services\Planning;

use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Services\Insights\RecurringOutlook;
use App\Support\BusinessDate;

/**
 * Abonelikler ve faturalar (ADR 0055): süren gider kuralları, yıllık yükleri ve
 * kurala bağlı işlemlerden okunan fiyat geçmişi. Yeni veri tutulmaz.
 *
 * Zam: sabit tutarlı kuralın son ödemesi kuraldaki tutardan yüksekse. Kural o
 * ödemeden sonra düzenlendiyse uyarı çıkmaz: kullanıcı yeni tutarı kendisi seçmiştir.
 * Durdurulan kural listede kalır, toplama girmez. Para birimleri ayrı toplanır.
 */
final class Subscriptions
{
    /** Yıllık abonelikte de önceki fiyat görünsün diye iki yıldan uzun. */
    private const HISTORY_DAYS = 800;

    private const MAX_PRICES = 6;

    /**
     * @return array{items: list<array{rule: RecurringRule, monthly: int, yearly: int, prices: list<array{date: string, minor: int}>, raised: array{minor: int, date: string, yearly_extra: int}|null}>, totals: array<string, array{monthly: int, yearly: int}>}
     */
    public static function of(int $userId): array
    {
        $rules = RecurringRule::with('account:id,name,currency', 'category:id,name', 'detail')
            ->where('user_id', $userId)->where('type', 'expense')->whereNotNull('next_run_on')
            ->whereHas('account', fn ($q) => $q->whereNull('archived_at'))
            ->orderBy('id')->get();
        $charges = Transaction::whereIn('recurring_rule_id', $rules->modelKeys())
            ->where('date', '>=', BusinessDate::today()->subDays(self::HISTORY_DAYS)->toDateString())
            ->orderByDesc('recurring_occurrence_on')->orderByDesc('id')
            ->toBase()->get(['recurring_rule_id', 'date', 'amount_minor', 'currency', 'updated_at'])
            ->groupBy('recurring_rule_id');

        $items = $totals = [];
        foreach ($rules as $rule) {
            // Kuralın hesabı değiştiyse eski birimdeki ödemeler karşılaştırılmaz.
            $own = ($charges[$rule->id] ?? collect())->where('currency', $rule->currency)->values();
            $prices = [];
            foreach ($own as $i => $charge) {
                // Yeniden eskiye gidilir; fiyatın ilk görüldüğü gün yazılır.
                if ((int) $charge->amount_minor !== (int) ($own[$i + 1]->amount_minor ?? 0)) {
                    $prices[] = ['date' => substr((string) $charge->date, 0, 10), 'minor' => (int) $charge->amount_minor];
                }
            }
            $last = $own->first();
            $minor = $rule->amount->minor;
            $raised = $last !== null && ! $rule->amount_varies && ! $rule->isPaused()
                && (int) $last->amount_minor > $minor && (string) $last->updated_at >= (string) $rule->updated_at
                ? ['minor' => (int) $last->amount_minor, 'date' => substr((string) $last->date, 0, 10), 'yearly_extra' => RecurringOutlook::yearly($rule, (int) $last->amount_minor - $minor)]
                : null;

            $yearly = RecurringOutlook::yearly($rule, $minor);
            $items[] = ['rule' => $rule, 'monthly' => intdiv($yearly, 12), 'yearly' => $yearly, 'prices' => array_slice($prices, 0, self::MAX_PRICES), 'raised' => $raised];
            if (! $rule->isPaused()) {
                $totals[$rule->currency] ??= ['monthly' => 0, 'yearly' => 0];
                $totals[$rule->currency]['yearly'] += $yearly;
                $totals[$rule->currency]['monthly'] += intdiv($yearly, 12);
            }
        }
        usort($items, fn (array $a, array $b) => [$a['rule']->isPaused(), $a['rule']->currency, -$a['yearly']] <=> [$b['rule']->isPaused(), $b['rule']->currency, -$b['yearly']]);
        ksort($totals);

        return ['items' => $items, 'totals' => $totals];
    }
}
