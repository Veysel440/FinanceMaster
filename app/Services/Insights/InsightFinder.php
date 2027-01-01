<?php

namespace App\Services\Insights;

use App\Domain\Expense\ExpenseClass;
use App\Domain\Insight\InsightType;
use App\Interface\BudgetRepositoryInterface;
use App\Models\Budget;
use App\Models\Goal;
use App\Services\Budget\BudgetCalendar;
use App\Services\Budget\Rollovers;
use App\Services\Cards\CashLine;
use App\Services\Categorization\ExpenseClasses;
use App\Services\Planning\EmergencyFund;
use App\Services\Planning\PaymentReminders;
use App\Services\Planning\RecurringSuggestions;
use App\Services\Planning\SpendingPlan;
use App\Services\Planning\Subscriptions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Kurallı içgörüler (ADR 0062): kullanıcının kendi kayıtlarından, dış hizmet ya
 * da yapay zekâ olmadan. Hiçbir şey yazmaz. Eşikler config/insights.php.
 *
 * Aylık kıyas: son tam ay ile ondan önceki üç kayıtlı ayın ortalaması. Üç ay
 * kaydı olmayan kullanıcıda aylık kıyas yapılmaz. Yalnızca ana para birimi.
 *
 * @phpstan-import-type Bucket from SpendingProfile
 *
 * @phpstan-type Found array{type: InsightType, subject: string, period: string, severity: string, amount_minor: int|null, data: array<string, mixed>}
 */
final class InsightFinder
{
    private const BASE_MONTHS = 3;

    /** Aynı türden en çok bu kadar içgörü. */
    private const PER_TYPE = ['category_increase' => 3, 'budget_fast' => 2, 'goal_at_risk' => 2, 'subscription_price' => 3];

    public function __construct(
        private SpendingProfile $profile,
        private ExpenseClasses $classes,
        private SpendingPlan $plan,
        private CashLine $line,
        private EmergencyFund $fund,
        private PaymentReminders $payments,
        private RecurringSuggestions $suggestions,
        private BudgetRepositoryInterface $budgets,
        private BudgetCalendar $calendar,
        private Rollovers $rollovers,
    ) {}

    /** @return list<Found> */
    public function find(int $userId, string $currency, CarbonImmutable $today): array
    {
        $today = $today->startOfDay();
        $minimum = (int) config('insights.spending_min_difference.'.$currency) * 100;
        $months = $this->profile->months($userId, $currency, $today->startOfMonth()->subMonths(EmergencyFund::HISTORY_MONTHS), $today);
        $fund = $this->fund->for($userId, $currency, $today, $months);
        unset($months[$today->format('Y-m')]);
        $recorded = SpendingProfile::recorded($months);

        $found = [
            ...$this->monthly($userId, $months, $recorded, $minimum),
            ...$this->seasonal($months, $recorded, $minimum, $today),
            ...$this->shortfall($userId, $currency, $today),
            ...$this->heavyWeek($userId, $currency, $recorded, $minimum, $today),
            ...$this->budgetPace($userId, $currency, $minimum, $today),
            ...$this->goals($userId, $currency, $today),
            ...$this->shrinkingFund($userId, $fund, $minimum, $today),
            ...$this->subscriptions($userId, $currency, $recorded, $today),
            ...$this->newRegular($userId, $currency, $today),
        ];

        $kept = [];
        $count = [];
        foreach ($found as $f) {
            $type = $f['type']->value;
            $count[$type] = ($count[$type] ?? 0) + 1;
            if ($count[$type] <= (self::PER_TYPE[$type] ?? 1)) {
                $kept[] = $f;
            }
        }

        return $kept;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Found
     */
    private static function make(InsightType $type, string $period, string $severity, ?int $amount, array $data = [], string|int $subject = ''): array
    {
        return ['type' => $type, 'subject' => (string) $subject, 'period' => $period, 'severity' => $severity, 'amount_minor' => $amount, 'data' => $data];
    }

    private static function rule(string $key): int
    {
        return (int) config('insights.rules.'.$key);
    }

    private static function percent(int $part, int $whole): int
    {
        return $whole > 0 ? intdiv($part * 100, $whole) : 0;
    }

    /**
     * Son tam ayın önceki üç kayıtlı aya göre değişimleri.
     *
     * @param  array<string, Bucket>  $months
     * @param  array<string, Bucket>  $recorded
     * @return list<Found>
     */
    private function monthly(int $userId, array $months, array $recorded, int $minimum): array
    {
        $period = (string) array_key_last($months);
        $base = array_slice(array_diff_key($recorded, [$period => true]), -self::BASE_MONTHS);
        if (! isset($recorded[$period]) || count($base) < self::BASE_MONTHS) {
            return [];
        }
        $last = $recorded[$period];
        $average = fn (callable $value): int => intdiv(array_sum(array_map($value, $base)), self::BASE_MONTHS);
        $optional = fn (array $b): int => $b['classes'][ExpenseClass::OptionalFixed->value] + $b['classes'][ExpenseClass::OptionalVariable->value];
        $grew = fn (int $now, int $before, string $rule): bool => $before > 0 && $now - $before >= $minimum && $now * 100 >= $before * (100 + self::rule($rule));
        $change = fn (int $now, int $before): array => ['amount' => $now, 'average' => $before, 'percent' => self::percent(abs($now - $before), $before)];
        $chosen = $this->classes->chosen($userId);
        $found = [];

        $increases = [];
        foreach ($last['categories'] as $id => $now) {
            $before = $average(fn (array $b) => $b['categories'][$id] ?? 0);
            if ($grew($now, $before, 'category_increase')) {
                $increases[$id] = $now - $before;
            }
        }
        arsort($increases);
        foreach ($increases as $id => $difference) {
            $found[] = self::make(InsightType::CategoryIncrease, $period, 'low', $difference, $change($last['categories'][$id], $last['categories'][$id] - $difference), $id);
        }

        // Artışın neredeyse tamamı tek kategoridense o içgörü yeterlidir.
        [$now, $before] = [$optional($last), $average($optional)];
        $fromOne = max([0, ...array_values(array_filter($increases, fn (int $id) => ! (ExpenseClass::tryFrom($chosen[$id] ?? '')?->isMandatory() ?? true), ARRAY_FILTER_USE_KEY))]);
        if ($grew($now, $before, 'optional_increase') && $fromOne * 100 < ($now - $before) * 80) {
            $found[] = self::make(InsightType::OptionalIncrease, $period, 'low', $now - $before, $change($now, $before));
        }

        $sums = ['expense' => $average(fn (array $b) => $b['expense']), 'income' => $average(fn (array $b) => $b['income']), 'mandatory' => $average(SpendingProfile::mandatory(...)), 'unclassified' => $average(fn (array $b) => $b['classes'][ExpenseClass::UNCLASSIFIED])];
        $classified = max(self::percent($last['classes'][ExpenseClass::UNCLASSIFIED], $last['expense']), self::percent($sums['unclassified'], $sums['expense'])) < self::rule('max_unclassified');
        $mandatory = SpendingProfile::mandatory($last);
        [$now, $before] = [self::percent($mandatory, $last['expense']), self::percent($sums['mandatory'], $sums['expense'])];
        // Pay, isteğe bağlı gider azaldığı için de büyür; o iyi haberdir.
        if ($classified && $now - $before >= self::rule('mandatory_points') && $mandatory - $sums['mandatory'] >= $minimum) {
            $found[] = self::make(InsightType::MandatoryRatio, $period, 'low', $mandatory - $sums['mandatory'], ['percent' => $now, 'before_percent' => $before]);
        }

        $incomes = array_column(array_slice($recorded, -EmergencyFund::AVERAGE_MONTHS), 'income');
        $regular = min(array_column($base, 'income')) * 2 >= max($incomes) && $sums['income'] > 0;
        $dropped = $regular && $last['income'] * 100 <= $sums['income'] * (100 - self::rule('income_drop')) && $minimum <= $sums['income'] - $last['income'];
        if ($dropped) {
            $found[] = self::make(InsightType::IncomeDrop, $period, 'medium', $last['income'] - $sums['income'], $change($last['income'], $sums['income']));
        }
        // Gelir düştüyse birikim oranı da düşer; aynı haberi iki kez vermeyelim.
        if (! $dropped && $regular && $last['income'] > 0) {
            [$now, $before] = [self::percent($last['income'] - $last['expense'], $last['income']), self::percent($sums['income'] - $sums['expense'], $sums['income'])];
            if ($before - $now >= self::rule('savings_points')) {
                $found[] = self::make(InsightType::SavingsRate, $period, 'low', $last['income'] - $last['expense'], ['percent' => $now, 'before_percent' => $before]);
            }
        }

        $debt = fn (array $b): int => $b['principal'] + $b['interest'];
        if ($last['income'] > 0 && $sums['income'] > 0) {
            [$now, $before] = [self::percent($debt($last), $last['income']), self::percent($average($debt), $sums['income'])];
            if ($now - $before >= self::rule('debt_points') && $debt($last) > $average($debt)) {
                $found[] = self::make(InsightType::DebtLoad, $period, 'medium', $debt($last), ['percent' => $now, 'before_percent' => $before]);
            }
        }

        // Tasarruf örneği: isteğe bağlı kategorilerin en büyüğü, üç ayda bir.
        $recent = [...array_slice($base, 1), $last];
        $averages = [];
        foreach (array_keys($last['categories']) as $id) {
            if (ExpenseClass::tryFrom($chosen[$id] ?? '')?->isMandatory() === false) {
                $averages[$id] = intdiv(array_sum(array_map(fn (array $b) => $b['categories'][$id] ?? 0, $recent)), count($recent));
            }
        }
        arsort($averages);
        $id = array_key_first($averages);
        if ($id !== null && $averages[$id] >= 4 * $minimum) {
            $cut = intdiv($averages[$id] * self::rule('saving_cut'), 100);
            $quarter = substr($period, 0, 5).'Q'.intdiv((int) substr($period, 5) + 2, 3);
            $found[] = self::make(InsightType::SavingOpportunity, $quarter, 'info', $cut, ['average' => $averages[$id], 'percent' => self::rule('saving_cut'), 'yearly' => $cut * 12], $id);
        }

        return $found;
    }

    /**
     * Gelecek ay, geçen yıl ortalamanın çok üstünde geçmişse.
     *
     * @param  array<string, Bucket>  $months
     * @param  array<string, Bucket>  $recorded
     * @return list<Found>
     */
    private function seasonal(array $months, array $recorded, int $minimum, CarbonImmutable $today): array
    {
        $next = $today->startOfMonth()->addMonth();
        $then = $months[$next->subYear()->format('Y-m')]['expense'] ?? 0;
        if (count($recorded) < 10 || $then === 0) {
            return [];
        }
        $average = intdiv(array_sum(array_column($recorded, 'expense')), count($recorded));

        return $then - $average >= $minimum && $then * 100 >= $average * (100 + self::rule('seasonal'))
            ? [self::make(InsightType::SeasonalPeak, $next->format('Y-m'), 'info', $then - $average, ['amount' => $then, 'average' => $average, 'percent' => self::percent($then - $average, $average)])] : [];
    }

    /** @return list<Found> Harcama planındaki ya da önümüzdeki 30 gündeki en düşük bakiye. */
    private function shortfall(int $userId, string $currency, CarbonImmutable $today): array
    {
        $plan = $this->plan->for($userId, $currency, $today);
        if ($plan['status'] === 'ok') {
            if ($plan['critical_on'] === null) {
                return [];
            }
            $below = $plan['lowest']['minor'] < 0;

            return [self::make(InsightType::CashShortfall, substr($plan['critical_on'], 0, 7), $below ? 'high' : 'medium', $plan['lowest']['minor'], ['date' => $plan['critical_on'], 'lowest_on' => $plan['lowest']['date'], 'below_zero' => $below])];
        }
        $f = array_column($this->line->forecasts($userId, 30, $today), null, 'currency')[$currency] ?? null;

        return $f !== null && $f['has_account'] && $f['start_minor'] > 0 && $f['lowest']['minor'] < 0
            ? [self::make(InsightType::CashShortfall, substr($f['lowest']['date'], 0, 7), 'high', $f['lowest']['minor'], ['date' => $f['lowest']['date'], 'lowest_on' => $f['lowest']['date'], 'below_zero' => true])] : [];
    }

    /**
     * @param  array<string, Bucket>  $recorded
     * @return list<Found>
     */
    private function heavyWeek(int $userId, string $currency, array $recorded, int $minimum, CarbonImmutable $today): array
    {
        $base = array_slice($recorded, -self::BASE_MONTHS);
        if (count($base) < self::BASE_MONTHS) {
            return [];
        }
        $due = array_filter($this->payments->upcoming($userId, 6, $today), fn (array $p) => $p['currency'] === $currency && ! in_array($p['kind'], [PaymentReminders::KIND_CANCEL, PaymentReminders::KIND_RECEIVABLE, PaymentReminders::KIND_CIRCLE_TURN, PaymentReminders::KIND_DEPOSIT], true) && $p['amount_minor'] !== null);
        $sum = array_sum(array_column($due, 'amount_minor'));
        $weekly = intdiv(array_sum(array_column($base, 'expense')) * 7, self::BASE_MONTHS * 30);

        return count($due) >= 2 && $sum >= $minimum && $weekly > 0 && $sum * 100 >= $weekly * self::rule('heavy_week')
            ? [self::make(InsightType::HeavyWeek, $today->format('o-\\WW'), 'medium', $sum, ['count' => count($due), 'average' => $weekly, 'date' => $today->addDays(6)->toDateString()])] : [];
    }

    /** @return list<Found> */
    private function budgetPace(int $userId, string $currency, int $minimum, CarbonImmutable $today): array
    {
        $periods = $this->calendar->for($userId);
        $period = $periods->containing($today);
        $budgets = Budget::where('user_id', $userId)->where('currency', $currency)->where('month', $period->month.'-01')->get();
        if ($budgets->isEmpty()) {
            return [];
        }
        $spent = $this->budgets->getSpentMinorForBudgets($userId, $budgets);
        $upcoming = $this->budgets->getSpentMinorForBudgets($userId, $budgets, $today->toDateString());
        $carries = $this->rollovers->carries($userId, $budgets, $periods, $spent);
        $found = [];
        foreach ($budgets as $b) {
            $pace = BudgetPace::of($spent[$b->id] ?? 0, $b->amount->minor + ($carries[$b->id]->minor ?? 0), $period->start, $today, $period->end, $upcoming[$b->id] ?? 0);
            // Dönemin ilk günlerindeki hız yanıltır: en az beşte biri geçmiş olmalı.
            $exceeded = $pace['state'] === 'exceeded';
            // Aşıldıysa gerçekleşen fark, aşılmadıysa dönem sonu tahmininin farkı.
            $over = ($exceeded ? $pace['spent'] : (int) $pace['projected']) - $pace['limit'];
            $fast = $exceeded || ($pace['state'] === 'pace' && $pace['progress'] >= 20 && $pace['projected'] * 100 >= $pace['limit'] * self::rule('budget_overrun'));
            if ($fast && $over > 0 && ($exceeded || $over >= intdiv($minimum, 2))) {
                $found[] = self::make(InsightType::BudgetFast, $period->month, $exceeded ? 'medium' : 'low', $over, ['exceeded' => $exceeded, 'spent' => $pace['spent'], 'limit' => $pace['limit'], 'percent' => $pace['percent'], 'progress' => $pace['progress']], $b->category_id);
            }
        }
        usort($found, fn (array $a, array $b) => $b['amount_minor'] <=> $a['amount_minor']);

        return $found;
    }

    /** @return list<Found> Bu hızla son tarihine yetişmeyen hedefler; açılalı en az bir ay olmuş. */
    private function goals(int $userId, string $currency, CarbonImmutable $today): array
    {
        $goals = Goal::active()->where('user_id', $userId)->where('currency', $currency)->where('created_at', '<=', $today->subDays(30))->where('end_date', '>', $today->toDateString())
            ->withSum(['contributions as recent_contributions_minor' => fn ($q) => $q->recent()], 'amount_minor')->get();
        $found = [];
        foreach ($goals as $goal) {
            if ($goal->onTrack() !== false) {
                continue;
            }
            $end = CarbonImmutable::parse($goal->end_date);
            $pace = $goal->recentMonthly()->minor;
            $needed = $goal->monthlyNeeded($today)->minor;
            $forecast = GoalForecast::of($goal->remaining()->minor, $pace, $today, $end);
            if ($forecast['state'] !== 'ok' || $forecast['slack'] < 0) {
                $found[] = self::make(InsightType::GoalAtRisk, $today->format('Y-m'), $end <= $today->addMonths(3) ? 'medium' : 'low', $needed - $pace, ['needed' => $needed, 'average' => $pace, 'date' => $end->toDateString()], $goal->id);
            }
        }
        usort($found, fn (array $a, array $b) => $b['amount_minor'] <=> $a['amount_minor']);

        return $found;
    }

    /**
     * Fon hesaplarının son 90 gündeki değişimi.
     *
     * @param  array<string, mixed>  $fund
     * @return list<Found>
     */
    private function shrinkingFund(int $userId, array $fund, int $minimum, CarbonImmutable $today): array
    {
        $ids = $fund['account_ids'];
        if ($ids === []) {
            return [];
        }
        $range = [$today->subDays(89)->toDateString(), $today->toDateString()];
        $moves = DB::table('transactions')->where('user_id', $userId)->whereIn('account_id', $ids)->whereBetween('date', $range)->groupBy('account_id')->selectRaw("account_id, SUM(CASE WHEN type = 'income' THEN amount_minor ELSE -amount_minor END) as net")->pluck('net', 'account_id');
        $in = DB::table('transfers')->where('user_id', $userId)->whereIn('to_account_id', $ids)->whereBetween('date', $range)->groupBy('to_account_id')->selectRaw('to_account_id, SUM(to_amount_minor) as total')->pluck('total', 'to_account_id');
        $out = DB::table('transfers')->where('user_id', $userId)->whereIn('from_account_id', $ids)->whereBetween('date', $range)->groupBy('from_account_id')->selectRaw('from_account_id, SUM(amount_minor) as total')->pluck('total', 'from_account_id');
        // Fonda olduğu gibi eksideki hesap sıfır sayılır; bu yüzden önceki tutar hesap hesap bulunur.
        $before = 0;
        foreach ($fund['accounts']->whereIn('id', $ids) as $account) {
            $before += max(0, (int) $account->balance?->minor - (int) ($moves[$account->id] ?? 0) - (int) ($in[$account->id] ?? 0) + (int) ($out[$account->id] ?? 0));
        }
        $net = $fund['cash_minor'] - $before;

        return $before > 0 && -$net >= $minimum && -$net * 100 >= $before * self::rule('fund_drop')
            ? [self::make(InsightType::FundShrinking, $today->format('Y-m'), 'medium', $net, ['amount' => $fund['cash_minor'], 'average' => $before, 'percent' => self::percent(-$net, $before)])] : [];
    }

    /**
     * @param  array<string, Bucket>  $recorded
     * @return list<Found>
     */
    private function subscriptions(int $userId, string $currency, array $recorded, CarbonImmutable $today): array
    {
        $found = [];
        $yearly = $count = 0;
        foreach (Subscriptions::of($userId)['items'] as $item) {
            $rule = $item['rule'];
            if ($rule->currency !== $currency) {
                continue;
            }
            if ($item['raised'] !== null) {
                $found[] = self::make(InsightType::SubscriptionPrice, substr($item['raised']['date'], 0, 7), 'low', $item['raised']['yearly_extra'], ['amount' => $item['raised']['minor'], 'average' => $rule->amount->minor, 'date' => $item['raised']['date']], $rule->id);
            }
            if (! $rule->isPaused() && ! $rule->amount_varies) {
                $yearly += $item['yearly'];
                $count++;
            }
        }
        usort($found, fn (array $a, array $b) => $b['amount_minor'] <=> $a['amount_minor']);
        $income = $recorded === [] ? 0 : intdiv(array_sum(array_column($recorded, 'income')) * 12, count($recorded));
        if ($count >= 2 && count($recorded) >= self::BASE_MONTHS && $income > 0 && $yearly * 100 >= $income * self::rule('subscriptions_income')) {
            $found[] = self::make(InsightType::SubscriptionYearly, $today->format('Y'), 'info', $yearly, ['count' => $count, 'percent' => self::percent($yearly, $income)]);
        }

        return $found;
    }

    /** @return list<Found> Kuralı olmayan düzenli giderler; tek içgörüde birleşir. */
    private function newRegular(int $userId, string $currency, CarbonImmutable $today): array
    {
        $new = array_filter($this->suggestions->open($userId), fn (array $s) => $s['type'] === 'expense' && $s['currency'] === $currency);

        return $new === [] ? [] : [self::make(InsightType::NewRegular, $today->format('Y-m'), 'info', array_sum(array_column($new, 'amount_minor')), ['count' => count($new)])];
    }
}
