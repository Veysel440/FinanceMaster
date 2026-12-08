<?php

namespace App\Services\Planning;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountService;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

/**
 * "Önümüzdeki N günde bakiyem ne olur?" tahmini, her para birimi için ayrı:
 *
 *   bakiye(gün) = bugünkü bakiye
 *               + o güne kadar planlanan gelirler − planlanan giderler (tekrarlayan kurallar)
 *               − günlük değişken harcama × geçen gün
 *
 * Değişken harcama, son VARIABLE_MONTHS tam ayın tekrarlayan kurala bağlı
 * olmayan giderlerinden çıkarılır: her ayın günlük ortalaması alınır;
 * beklenen için ortanca, iyimser/kötümser sınırlar için en düşük/en yüksek
 * ay kullanılır. Düzensiz gelirler (prim, satış) tahmine girmez; tahmin
 * bilerek temkinlidir.
 */
class CashflowForecast
{
    public const VARIABLE_MONTHS = 3;

    public function __construct(
        private AccountService $accounts,
        private PlannedItems $planned,
    ) {}

    /**
     * @return list<array{currency: string, start_minor: int, planned_income_minor: int, planned_expense_minor: int, daily_variable_minor: array{low: int, expected: int, high: int}, end_minor: array{low: int, expected: int, high: int}, lowest: array{date: string, minor: int}, points: list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>, items: list<array{date: string, source: string, ref_id: int, rule_id: int|null, title: string, type: string, amount_minor: int}>}>
     */
    public function forecast(int $userId, int $days, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        $horizon = $today->addDays($days);

        $accounts = Account::where('user_id', $userId)->active()->get();
        $this->accounts->attachBalances($accounts);
        $balances = [];
        foreach ($accounts as $account) {
            $currency = $account->opening_balance->currency->value;
            $balances[$currency] = ($balances[$currency] ?? 0) + ($account->balance->minor ?? 0);
        }

        // İleri tarihli girilmiş işlemler bakiyeye girmez (ADR 0022); tahminde
        // kendi günlerinde planlanmış kalem olarak yer alır.
        $planned = [...$this->planned->until($userId, $horizon), ...$this->futureTransactions($accounts->modelKeys(), $today, $horizon)];

        $result = [];
        foreach ($balances as $currency => $start) {
            $items = array_values(array_filter($planned, fn ($i) => $i['currency'] === $currency));
            $rates = $this->dailyVariableRates($userId, $currency, $today);

            // Gün gün planlanan net değişim; vadesi geçmiş tekrarlar bugüne (0. gün) düşer.
            $byDay = array_fill(0, $days + 1, 0);
            $plannedIncome = 0;
            $plannedExpense = 0;
            foreach ($items as $item) {
                $offset = max(0, (int) $today->diffInDays($item['date'], false));
                $signed = $item['type'] === 'income' ? $item['amount_minor'] : -$item['amount_minor'];
                $byDay[$offset] += $signed;
                if ($item['type'] === 'income') {
                    $plannedIncome += $item['amount_minor'];
                } else {
                    $plannedExpense += $item['amount_minor'];
                }
            }

            $points = [];
            $running = $start;
            $lowest = ['date' => $today->toDateString(), 'minor' => PHP_INT_MAX];
            for ($d = 0; $d <= $days; $d++) {
                $running += $byDay[$d];
                $date = $today->addDays($d)->toDateString();
                $point = [
                    'date' => $date,
                    // Bugünün değişken harcaması henüz bakiyeye yansımış sayılır; d. günde d günlük harcama.
                    'expected_minor' => $running - $rates['expected'] * $d,
                    'low_minor' => $running - $rates['high'] * $d,
                    'high_minor' => $running - $rates['low'] * $d,
                ];
                $points[] = $point;
                if ($point['expected_minor'] < $lowest['minor']) {
                    $lowest = ['date' => $date, 'minor' => $point['expected_minor']];
                }
            }
            $last = $points[array_key_last($points)];

            $result[] = [
                'currency' => $currency,
                'start_minor' => $start,
                'planned_income_minor' => $plannedIncome,
                'planned_expense_minor' => $plannedExpense,
                'daily_variable_minor' => $rates,
                'end_minor' => ['low' => $last['low_minor'], 'expected' => $last['expected_minor'], 'high' => $last['high_minor']],
                'lowest' => $lowest,
                'points' => $points,
                'items' => array_map(fn ($i) => [
                    'date' => ($i['date']->lessThan($today) ? $today : $i['date'])->toDateString(),
                    'source' => $i['source'],
                    'ref_id' => $i['ref_id'],
                    'rule_id' => $i['rule_id'],
                    'title' => $i['title'],
                    'type' => $i['type'],
                    'amount_minor' => $i['amount_minor'],
                ], $items),
            ];
        }

        // Kullanıcının ana para birimi önce.
        $main = (string) User::whereKey($userId)->value('currency');
        usort($result, fn ($a, $b) => [$a['currency'] !== $main, $a['currency']] <=> [$b['currency'] !== $main, $b['currency']]);

        return $result;
    }

    /**
     * @param  list<int>  $accountIds
     * @return list<array{date: CarbonImmutable, source: 'transaction', ref_id: int, rule_id: null, title: string, type: string, amount_minor: int, currency: string, account_id: int}>
     */
    private function futureTransactions(array $accountIds, CarbonImmutable $today, CarbonImmutable $horizon): array
    {
        if ($accountIds === []) {
            return [];
        }

        return Transaction::with('category:id,name')
            ->whereIn('account_id', $accountIds)
            ->where('date', '>', $today->toDateString())
            ->where('date', '<=', $horizon->toDateString())
            ->orderBy('date')->orderBy('id')
            ->get()
            ->map(fn (Transaction $t) => [
                'date' => CarbonImmutable::parse($t->date->toDateString()),
                'source' => 'transaction',
                'ref_id' => $t->id,
                'rule_id' => null,
                'title' => $t->description ?: (string) $t->category?->name,
                'type' => $t->type,
                'amount_minor' => $t->amount->minor,
                'currency' => $t->currency,
                'account_id' => $t->account_id,
            ])
            ->all();
    }

    /**
     * Son tam ayların her biri için kurala bağlı olmayan giderin günlük ortalaması.
     *
     * @return array{low: int, expected: int, high: int} Alt birim / gün.
     */
    private function dailyVariableRates(int $userId, string $currency, CarbonImmutable $today): array
    {
        $rates = [];
        for ($i = 1; $i <= self::VARIABLE_MONTHS; $i++) {
            $month = $today->startOfMonth()->subMonthsNoOverflow($i);
            $sum = (int) Transaction::where('user_id', $userId)
                ->where('currency', $currency)
                ->where('type', 'expense')
                ->whereNull('recurring_rule_id')
                // Taksitler planlı kalemdir; değişken harcamaya ikinci kez sayılmaz.
                ->whereNull('installment_plan_id')
                ->whereBetween('date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
                ->sum('amount_minor');
            $rates[] = intdiv($sum, $month->daysInMonth);
        }
        sort($rates);

        return ['low' => $rates[0], 'expected' => $rates[intdiv(count($rates), 2)], 'high' => $rates[count($rates) - 1]];
    }
}
