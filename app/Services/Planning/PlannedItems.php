<?php

namespace App\Services\Planning;

use App\Models\Account;
use App\Models\RecurringRule;
use Carbon\CarbonImmutable;

/**
 * Tekrarlayan kurallardan henüz yazılmamış (planlanan) gelir/giderler.
 * Takvim ve nakit akışı tahmini aynı listeyi kullanır. Durdurulmuş
 * kurallar ve arşivlenmiş hesapların kuralları plana girmez.
 */
class PlannedItems
{
    /**
     * @return list<array{date: CarbonImmutable, rule_id: int, title: string, type: string, amount_minor: int, currency: string, account_id: int}>
     */
    public function until(int $userId, CarbonImmutable $to): array
    {
        $activeAccounts = Account::where('user_id', $userId)->active()->pluck('id')->all();

        $rules = RecurringRule::with('category')
            ->where('user_id', $userId)
            ->whereNull('paused_at')
            ->whereNotNull('next_run_on')
            ->whereIn('account_id', $activeAccounts)
            ->whereDate('next_run_on', '<=', $to->toDateString())
            ->get();

        $items = [];
        foreach ($rules as $rule) {
            foreach ($rule->pendingOccurrencesUntil($to) as $date) {
                $items[] = [
                    'date' => $date,
                    'rule_id' => $rule->id,
                    'title' => $rule->description ?: (string) $rule->category?->name,
                    'type' => $rule->type,
                    'amount_minor' => $rule->amount->minor,
                    'currency' => $rule->currency,
                    'account_id' => $rule->account_id,
                ];
            }
        }

        usort($items, fn ($a, $b) => [$a['date'], $a['rule_id']] <=> [$b['date'], $b['rule_id']]);

        return $items;
    }
}
