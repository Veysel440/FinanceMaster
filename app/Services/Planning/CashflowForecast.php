<?php

namespace App\Services\Planning;

use App\Models\Account;
use App\Models\User;
use App\Services\AccountService;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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
 * ay kullanılır. Kullanıcının hiçbir şey yazmadığı ay "harcama yok" değil
 * "veri yok" demektir, ortalamaya girmez; kaç ayın kullanıldığı söylenir.
 * Düzensiz gelirler (prim, satış) tahmine girmez; tahmin bilerek temkinlidir.
 *
 * Hesabı olmayan para birimindeki borçlar da kendi birimiyle, sıfırdan
 * başlayan ayrı bir tahminde görünür; birimler toplanmaz (ADR 0047).
 */
class CashflowForecast
{
    public const VARIABLE_MONTHS = 3;

    public function __construct(
        private AccountService $accounts,
        private PlannedItems $planned,
    ) {}

    /**
     * $onlyRules: `items` yalnızca düzenli kuralların kalemleridir (senaryolar yalnızca onları
     * değiştirir); ileri tarihli işlemler gün gün toplanmış okunur. Bakiye çizgisi aynıdır.
     *
     * @return list<array{currency: string, has_account: bool, history_months: int, start_minor: int, planned_income_minor: int, planned_expense_minor: int, expected_expense_minor: int, daily_variable_minor: array{low: int, expected: int, high: int}, end_minor: array{low: int, expected: int, high: int}, lowest: array{date: string, minor: int}, points: list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>, items: list<array{date: string, source: string, ref_id: int, rule_id: int|null, title: string, type: string, amount_minor: int, account_id: int|null}>}>
     */
    public function forecast(int $userId, int $days, ?CarbonImmutable $today = null, bool $onlyRules = false): array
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
        $planned = [...$this->planned->until($userId, $horizon, $today), ...$this->futureTransactions($accounts->modelKeys(), $today, $horizon, $onlyRules)];

        $history = $this->variableHistory($userId, $today);
        $result = [];
        $offsets = [];
        foreach ($balances + array_fill_keys(array_column($planned, 'currency'), 0) as $currency => $start) {
            $hasAccount = isset($balances[$currency]);
            $items = array_values(array_filter($planned, fn ($i) => $i['currency'] === $currency));
            // Hesabı kalmayan birimde günlük harcama da sürmez; yalnızca borç kalır.
            $rates = $this->dailyVariableRates($hasAccount ? array_map(fn (array $m) => $m['daily'][$currency] ?? 0, $history) : []);

            // Gün gün planlanan net değişim; vadesi geçmiş tekrarlar bugüne (0. gün) düşer.
            $byDay = array_fill(0, $days + 1, 0);
            $plannedIncome = 0;
            $plannedExpense = 0;
            foreach ($items as $item) {
                $offset = $offsets[$item['date']->getTimestamp()] ??= max(0, (int) $today->diffInDays($item['date'], false));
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
                'has_account' => $hasAccount,
                'history_months' => count($history),
                'start_minor' => $start,
                'planned_income_minor' => $plannedIncome,
                'planned_expense_minor' => $plannedExpense,
                'expected_expense_minor' => $plannedExpense + $rates['expected'] * $days,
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
                    'account_id' => $i['account_id'],
                ], $onlyRules ? array_values(array_filter($items, fn ($i) => $i['rule_id'] !== null)) : $items),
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
    private function futureTransactions(array $accountIds, CarbonImmutable $today, CarbonImmutable $horizon, bool $daily): array
    {
        if ($accountIds === []) {
            return [];
        }

        // Model kurulmaz, aynı günün tarihi paylaşılır: ileri tarihli kayıt sayısı sınırsızdır.
        $dates = [];
        $items = [];
        $rows = DB::table('transactions')->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->whereIn('transactions.account_id', $accountIds)
            ->where('transactions.date', '>', $today->toDateString())
            ->where('transactions.date', '<=', $horizon->toDateString())
            ->when($daily, fn ($q) => $q->groupBy('transactions.account_id', 'transactions.date', 'transactions.type', 'transactions.currency')
                ->selectRaw("0 AS id, transactions.date, transactions.type, SUM(transactions.amount_minor) AS amount_minor, transactions.currency, transactions.account_id, '' AS description, '' AS name"), fn ($q) => $q
                ->orderBy('transactions.date')->orderBy('transactions.id')
                ->select(['transactions.id', 'transactions.date', 'transactions.type', 'transactions.amount_minor', 'transactions.currency', 'transactions.account_id', 'transactions.description', 'categories.name']))
            ->cursor();
        foreach ($rows as $t) {
            $day = substr((string) $t->date, 0, 10);
            $items[] = [
                'date' => $dates[$day] ??= CarbonImmutable::parse($day),
                'source' => 'transaction',
                'ref_id' => (int) $t->id,
                'rule_id' => null,
                'title' => (string) ($t->description ?: $t->name),
                'type' => (string) $t->type,
                'amount_minor' => (int) $t->amount_minor,
                'currency' => (string) $t->currency,
                'account_id' => (int) $t->account_id,
            ];
        }

        return $items;
    }

    /**
     * Kullanıcının elle ya da ekstreyle kayıt yazdığı son tam aylar ve o
     * aylarda birim başına, kurala bağlı olmayan giderin günlük ortalaması.
     *
     * @return list<array{daily: array<string, int>}>
     */
    private function variableHistory(int $userId, CarbonImmutable $today): array
    {
        $first = $today->startOfMonth()->subMonthsNoOverflow(self::VARIABLE_MONTHS);
        // Düzenli işlem, taksit ve kredi faizi planlı kalemdir; değişken harcamaya ikinci kez sayılmaz.
        // Koşul toplamın içinde: WHERE'de olunca MySQL yanlış dizini seçebiliyor (bkz. RecurringDetector).
        $own = 'recurring_rule_id IS NULL AND installment_plan_id IS NULL AND loan_id IS NULL';
        $rows = DB::table('transactions')->where('user_id', $userId)
            ->whereBetween('date', [$first->toDateString(), $today->startOfMonth()->subDay()->toDateString()])
            ->groupByRaw('currency, YEAR(date), MONTH(date)')
            ->selectRaw("currency, YEAR(date) AS y, MONTH(date) AS m, SUM(CASE WHEN {$own} THEN 1 ELSE 0 END) AS own, SUM(CASE WHEN {$own} AND type = 'expense' THEN amount_minor ELSE 0 END) AS spent")
            ->get()->groupBy(fn (object $r) => sprintf('%04d-%02d', $r->y, $r->m));

        $months = [];
        foreach ($rows as $key => $currencies) {
            if ((int) $currencies->sum('own') > 0) {
                $days = CarbonImmutable::parse($key.'-01')->daysInMonth;
                $months[] = ['daily' => $currencies->mapWithKeys(fn (object $r) => [(string) $r->currency => intdiv((int) $r->spent, $days)])->all()];
            }
        }

        return $months;
    }

    /**
     * @param  list<int>  $rates  Veri olan ayların günlük harcaması.
     * @return array{low: int, expected: int, high: int} Alt birim / gün.
     */
    private function dailyVariableRates(array $rates): array
    {
        if ($rates === []) {
            return ['low' => 0, 'expected' => 0, 'high' => 0];
        }
        sort($rates);

        // İki ay varsa yükseği beklenendir: tahmin temkinli kalır.
        return ['low' => $rates[0], 'expected' => $rates[intdiv(count($rates), 2)], 'high' => $rates[count($rates) - 1]];
    }
}
