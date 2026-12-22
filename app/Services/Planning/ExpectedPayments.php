<?php

namespace App\Services\Planning;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\RecurringPending;
use App\Models\RecurringRule;

/**
 * Bankadan gelmesi beklenen, henüz yazılmamış düzenli ödemeler (ADR 0054): bekleyen
 * faturalar ve her kuralın sıradaki tekrarı. Ekstre ve SMS satırı bunlarla eşleşirse
 * işlem o tekrar olarak yazılır, kural günü gelince ikincisini yazmaz.
 */
final class ExpectedPayments
{
    /**
     * @param  list<int>  $accountIds
     * @return list<array{rule_id: int, account_id: int, type: string, date: string, minor: int, currency: string, text: string|null, varies: bool, category_id: int}>
     */
    public static function between(int $userId, array $accountIds, string $from, string $to): array
    {
        $item = fn (RecurringRule $rule, string $date): array => [
            'rule_id' => $rule->id, 'account_id' => $rule->account_id, 'type' => $rule->type, 'date' => $date, 'minor' => $rule->amount->minor, 'currency' => $rule->currency,
            'text' => $rule->description, 'varies' => (bool) $rule->amount_varies, 'category_id' => $rule->category_id,
        ];

        $items = [];
        foreach (RecurringPending::with('rule')->where('user_id', $userId)->whereBetween('due_on', [$from, $to])->orderBy('id')->get() as $pending) {
            if ($pending->rule !== null && in_array($pending->rule->account_id, $accountIds, true)) {
                $items[] = $item($pending->rule, $pending->due_on->toDateString());
            }
        }
        $next = RecurringRule::where('user_id', $userId)->whereIn('account_id', $accountIds)
            ->whereNull('paused_at')->whereBetween('next_run_on', [$from, $to])->orderBy('id')->get();
        foreach ($next as $rule) {
            $items[] = $item($rule, (string) $rule->next_run_on?->toDateString());
        }

        return $items;
    }

    /**
     * Başka kayıtla eşleşmeyen satırların karşıladığı beklenen ödemeler.
     *
     * @param  array<int, array{account_id: int, type: string, date: string, minor: int, texts: list<string|null>}>  $lines
     * @return array<int, array{uncertain: bool, category_id: int, payment: array{rule_id: int, date: string, description: string|null, amount: string, amount_varies: bool}}> Satır → ödeme.
     */
    public static function match(int $userId, array $lines): array
    {
        if ($lines === []) {
            return [];
        }
        $dates = array_column($lines, 'date');
        $day = fn (string $date, string $shift): string => date('Y-m-d', (int) strtotime($date.' '.$shift.RecurringMatcher::DAYS.' days'));
        $expected = self::between($userId, array_values(array_unique(array_column($lines, 'account_id'))), $day(min($dates), '-'), $day(max($dates), '+'));

        return array_map(function (array $match) use ($expected) {
            $payment = $expected[$match['record']];

            return [
                // Tutar farkı burada soru değildir: bankadaki tutar yazılır.
                'uncertain' => $match['uncertain'] && $match['same_amount'],
                'category_id' => $payment['category_id'],
                'payment' => [
                    'rule_id' => $payment['rule_id'], 'date' => $payment['date'], 'description' => $payment['text'],
                    'amount' => Money::ofMinor($payment['minor'], Currency::from($payment['currency']))->toDecimal(), 'amount_varies' => $payment['varies'],
                ],
            ];
        }, RecurringMatcher::match($lines, $expected));
    }
}
