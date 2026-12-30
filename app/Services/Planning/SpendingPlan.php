<?php

namespace App\Services\Planning;

use App\Models\SpendingPlanSetting;
use App\Services\Cards\CardLedger;
use App\Services\Cards\CashLine;
use App\Services\Cards\CashTiming;
use App\Services\Cards\TrackedPayoff;
use App\Services\Goals\PlannedSavings;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sonraki gelire kadar ne kadar harcanabilir? (ADR 0059)
 *
 * Çizgi nakit akışı tahmininden gelir (CashLine): yalnızca harcama hesapları,
 * kart borcu son ödeme gününde. Gelir günü döneme girmez; gelecek maaş bugünün
 * parası sayılmaz.
 *
 *   serbest       = eldeki para + dönemdeki gelirler − ödemeler − birikim − güvenlik payı
 *   günlük limit  = her d günü için (o güne kadar kalan) / (d + 1) değerlerinin en küçüğü
 *
 * Böylece limit her gün harcansa bile hiçbir günün bakiyesi güvenlik payının
 * altına inmez; dönem ortasındaki büyük ödeme limiti düşürür. Alışılmış günlük
 * harcama limitten düşülmez (limit zaten onun yeridir); yalnızca "bugünlük ek
 * tutar" ve en düşük bakiye tahmininde bir kez sayılır.
 *
 * @phpstan-import-type Points from CashTiming
 */
final class SpendingPlan
{
    public function __construct(
        private CashLine $cashLine,
        private NextIncome $nextIncome,
        private PlannedSavings $plannedSavings,
        private PlanningAccounts $accounts,
        private TrackedPayoff $trackedPayoff,
    ) {}

    public static function settings(int $userId, string $currency): SpendingPlanSetting
    {
        return SpendingPlanSetting::where('user_id', $userId)->where('currency', $currency)->first()
            ?? new SpendingPlanSetting(['user_id' => $userId, 'currency' => $currency]);
    }

    /**
     * `status` ok değilse yalnızca ortak alanlar doludur.
     *
     * @return array<string, mixed>
     */
    public function for(int $userId, string $currency, CarbonImmutable $today): array
    {
        return SharedReads::block(fn () => $this->build($userId, $currency, $today->startOfDay()));
    }

    /** @return array<string, mixed> */
    private function build(int $userId, string $currency, CarbonImmutable $today): array
    {
        $settings = self::settings($userId, $currency);
        $candidates = $this->accounts->candidates($userId, $currency);
        $spending = $this->accounts->selected($userId, PlanningAccounts::SPENDING, $candidates);
        $common = ['currency' => $currency, 'settings' => $settings, 'accounts' => $candidates, 'account_ids' => $spending];
        if ($spending === []) {
            return [...$common, 'status' => 'no_account'];
        }
        $next = $this->nextIncome->find($userId, $settings, $today);
        if ($next === null) {
            return [...$common, 'status' => 'needs_period'];
        }

        $end = $today->addDays($next['days'] - 1);
        $line = $this->cashLine->build($userId, $currency, $next['days'] - 1, $today, $spending);
        $forecast = $line['forecast'];
        if ($forecast === null) {
            return [...$common, 'status' => 'no_account'];
        }
        $rate = $forecast['daily_variable_minor']['expected'];
        $cardIds = array_column($line['cards'], 'account_id');

        // Eldeki para: hesap bakiyeleri. Kart borcu burada değil, ödeme gününde; kartın fazla ödemesi de para değildir.
        $debts = array_sum(array_column($line['cards'], 'debt_minor'));
        $credit = array_sum(array_column($line['cards'], 'credit_minor'));
        $cash = $forecast['start_minor'] + $debts - $credit;

        $endDate = $end->toDateString();
        $items = [];
        $add = function (string $kind, string $date, string $title, string $type, int $minor, bool $estimated, ?int $refId) use (&$items) {
            $items[] = ['kind' => $kind, 'date' => $date, 'title' => $title, 'type' => $type, 'amount_minor' => $minor, 'estimated' => $estimated, 'ref_id' => $refId];
        };
        foreach ($forecast['items'] as $i) {
            if (! in_array($i['account_id'], $cardIds, true)) {
                $kind = match (true) {
                    $i['type'] === 'income' => 'income',
                    $i['source'] === 'recurring' => $i['estimated'] ? 'estimated' : 'bill',
                    $i['source'] === 'loan', $i['source'] === 'debt' => $i['source'],
                    default => 'other',
                };
                $add($kind, $i['date'], $i['title'], $i['type'], $i['amount_minor'], $i['estimated'], $i['ref_id']);
            }
        }
        // İzlenen borçtan çıkış planı varsa o kartlara bütün ekstre değil, plandaki tutar ödenir (ADR 0084).
        $tracked = $currency === 'TRY' ? $this->trackedPayoff->payments($userId, $line['payments'], $today, $end) : null;
        foreach ($tracked['payments'] ?? $line['payments'] as $p) {
            if ($p['date'] <= $endDate) {
                $add('card', $p['date'], $p['title'], 'expense', $p['amount_minor'], $p['estimated'], $p['account_id']);
            }
        }

        // Birikim ve hesaplar arası ileri tarihli transferler: para yalnızca harcama hesaplarından çıkarsa.
        $extra = [];
        $dayOf = fn (string $date): int => max(0, (int) round($today->diffInDays(CarbonImmutable::parse($date, $today->getTimezone()), false)));
        foreach ($tracked === null ? [] : [[1, $tracked['payments']], [-1, $line['payments']]] as [$sign, $payments]) {
            foreach ($payments as $p) {
                $extra[] = ['day' => $dayOf($p['date']), 'minor' => $sign * $p['amount_minor']];
            }
        }
        $move = function (string $kind, string $date, string $title, string $type, int $minor, ?int $refId) use ($add, &$extra, $dayOf) {
            $add($kind, $date, $title, $type, $minor, false, $refId);
            $extra[] = ['day' => $dayOf($date), 'minor' => $type === 'income' ? -$minor : $minor];
        };
        foreach ($this->plannedSavings->until($userId, $currency, $end, $today) as $s) {
            $leaves = $s['from_account_id'] === null || (in_array($s['from_account_id'], $spending, true) && ! in_array($s['to_account_id'], $spending, true));
            if ($leaves) {
                $move('saving', $s['date']->toDateString(), $s['title'], 'expense', $s['amount_minor'], $s['goal_id']);
            }
        }
        if ($settings->savings_minor > 0) {
            $move('saving', $today->toDateString(), '', 'expense', $settings->savings_minor, null);
        }
        foreach ($this->transfers($userId, $spending, $cardIds, $today, $endDate) as $t) {
            $move($t['out'] ? 'saving' : 'income', $t['date'], $t['title'], $t['out'] ? 'expense' : 'income', $t['minor'], null);
        }
        $extra = [...$extra, ...$line['credits']];
        usort($items, fn (array $a, array $b) => [$a['date'], $a['type'] === 'income' ? 0 : 1, $a['kind'], (int) $a['ref_id']] <=> [$b['date'], $b['type'] === 'income' ? 0 : 1, $b['kind'], (int) $b['ref_id']]);

        $points = CashTiming::pay($line['points'], $extra);
        $reserve = (int) $settings->reserve_minor;
        $spentToday = $this->spentToday($userId, [...$spending, ...$cardIds], $today);
        // Limit gün başına göre: bugün harcanan geri eklenir, sonra limitle kıyaslanır.
        $lowered = $this->lowered($userId, $spentToday, array_column($line['cards'], 'debt_minor', 'account_id'), $today);
        // Plandaki kartın ödemesi sabittir: bugünkü kart harcaması onu artırmadığı için geri eklenmez.
        $lowered = array_diff_key($lowered, array_flip($tracked['card_ids'] ?? []));
        $morning = CashTiming::pay($points, array_map(fn (int $account, int $minor) => ['day' => $line['timing']->dueDay($line['cycles'][$account] ?? null, $today), 'minor' => -$minor], array_keys($lowered), $lowered));
        $spentToday = array_sum($spentToday);

        $daily = PHP_INT_MAX;
        $limitedBy = null;
        foreach ($morning as $d => $p) {
            // Alışılmış harcama tahminden geri eklenir: limit onun yerine geçer.
            $room = $p['expected_minor'] + $rate * $d - $reserve;
            $perDay = $room <= 0 ? 0 : intdiv($room, $d + 1);
            if ($perDay < $daily) {
                $daily = $perDay;
                $limitedBy = $p['date'];
            }
        }

        $lowest = ['date' => $today->toDateString(), 'minor' => PHP_INT_MAX];
        $criticalOn = null;
        foreach ($points as $p) {
            if ($p['expected_minor'] < $lowest['minor']) {
                $lowest = ['date' => $p['date'], 'minor' => $p['expected_minor']];
            }
            if ($criticalOn === null && $p['expected_minor'] < $reserve) {
                $criticalOn = $p['date'];
            }
        }

        $sum = fn (string ...$kinds) => array_sum(array_map(fn (array $i) => in_array($i['kind'], $kinds, true) ? $i['amount_minor'] : 0, $items));
        $payments = ['bills' => $sum('bill'), 'estimated' => $sum('estimated'), 'loans' => $sum('loan'), 'cards' => $sum('card'), 'debts' => $sum('debt'), 'other' => $sum('other')];
        $free = $cash + $sum('income') - array_sum($payments) - $sum('saving') - $reserve;
        $known = $forecast['history_months'] > 0;

        return [
            ...$common,
            'status' => 'ok',
            'source' => $next['source'],
            'payday' => $next['payday'],
            'income_title' => $next['title'],
            'rule_id' => $next['rule_id'],
            'start' => $today,
            'end' => $end,
            'days' => $next['days'],
            'cash_minor' => $cash,
            'income_minor' => $sum('income'),
            'payments' => $payments,
            'card_plan' => $tracked !== null,
            'savings_minor' => $sum('saving'),
            'reserve_minor' => $reserve,
            'free_minor' => $free,
            'daily_minor' => $daily,
            'weekly_minor' => $daily * min(7, $next['days']),
            // Limit, dönem sonundan önceki bir günün ödemesi yüzünden düşük mü?
            'limited_by' => $limitedBy === $endDate ? null : $limitedBy,
            // Alışılmış harcama bilinmeden "ek tutar" iyimser olurdu.
            'extra_minor' => $known ? max(0, $lowest['minor'] - $reserve - max(0, $rate - $spentToday)) : null,
            'usual_daily_minor' => $known ? $rate : null,
            'today_spent_minor' => $spentToday,
            'lowest' => $lowest,
            'critical_on' => $criticalOn,
            'estimated_count' => count(array_filter($items, fn (array $i) => $i['kind'] === 'estimated')),
            'history_months' => $forecast['history_months'],
            'reliability' => $this->reliability($forecast['history_months'], $next['source'], $payments['estimated'] > 0, array_filter($line['cards'], fn (array $c) => $c['last_statement'] === null && $c['debt_minor'] > 0) !== []),
            'items' => $items,
        ];
    }

    /**
     * Bugün bu hesaplardan yapılan, plana bağlı olmayan harcama. İptali harcamasını
     * geçen hesapta sıfırdır: geri gelen para zaten bakiyededir.
     *
     * @param  list<int>  $accountIds
     * @return array<int, int> hesap => tutar
     */
    private function spentToday(int $userId, array $accountIds, CarbonImmutable $today): array
    {
        return array_map(fn ($total) => max(0, (int) $total), DB::table('transactions')->where('user_id', $userId)->where('date', $today->toDateString())->where('type', 'expense')
            ->whereIn('account_id', $accountIds)->whereNull('recurring_rule_id')->whereNull('installment_plan_id')->whereNull('loan_id')
            ->groupBy('account_id')->selectRaw('account_id, SUM(amount_minor) as total')->pluck('total', 'account_id')->all());
    }

    /**
     * Bugünkü harcamanın eldeki parayı gerçekten azaltan bölümü: kartın fazla ödemesinden karşılanan pay azaltmaz.
     *
     * @param  array<int, int>  $spent
     * @param  array<int, int>  $debts  Kartların şu anki borcu.
     * @return array<int, int>
     */
    private function lowered(int $userId, array $spent, array $debts, CarbonImmutable $today): array
    {
        $cards = array_keys(array_intersect_key($spent, $debts));
        if ($cards !== []) {
            $ledger = CardLedger::forUser($userId, $today, $today);
            foreach ($cards as $id) {
                $spent[$id] = min($spent[$id], $debts[$id] + $ledger->paid($id, $today, $today));
            }
        }

        return $spent;
    }

    /**
     * Harcama hesaplarıyla diğer hesaplar arasındaki ileri tarihli transferler.
     * Karta giden transfer sayılmaz: kart borcu zaten ödeme gününde düşülür.
     *
     * @param  list<int>  $spending
     * @param  list<int>  $cardIds
     * @return list<array{date: string, title: string, minor: int, out: bool}>
     */
    private function transfers(int $userId, array $spending, array $cardIds, CarbonImmutable $today, string $end): array
    {
        $rows = DB::table('transfers')->where('user_id', $userId)->where('date', '>', $today->toDateString())->where('date', '<=', $end)
            ->whereNotNull('from_account_id')->whereNotNull('to_account_id')->orderBy('date')->orderBy('id')
            ->get(['date', 'amount_minor', 'to_amount_minor', 'description', 'from_account_id', 'to_account_id']);
        $moves = [];
        foreach ($rows as $t) {
            $out = in_array((int) $t->from_account_id, $spending, true);
            if ($out === in_array((int) $t->to_account_id, $spending, true) || in_array((int) $t->to_account_id, $cardIds, true) || in_array((int) $t->from_account_id, $cardIds, true)) {
                continue;
            }
            $moves[] = ['date' => substr((string) $t->date, 0, 10), 'title' => (string) $t->description, 'minor' => (int) ($out ? $t->amount_minor : $t->to_amount_minor), 'out' => $out];
        }

        return $moves;
    }

    /** @return array{level: 'high'|'medium'|'low', reasons: list<string>} */
    private function reliability(int $historyMonths, string $source, bool $estimated, bool $cardWithoutDay): array
    {
        $reasons = array_keys(array_filter([
            'no_history' => $historyMonths === 0,
            'short_history' => $historyMonths > 0 && $historyMonths < CashflowForecast::VARIABLE_MONTHS,
            'payday_guess' => $source === 'detected',
            'estimated_bills' => $estimated,
            'card_day' => $cardWithoutDay,
        ]));

        return ['level' => $historyMonths === 0 ? 'low' : ($reasons === [] ? 'high' : 'medium'), 'reasons' => $reasons];
    }
}
