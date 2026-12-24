<?php

namespace App\Services\Health;

use App\Interface\BudgetRepositoryInterface;
use App\Models\Budget;
use App\Models\InstallmentPlan;
use App\Services\Budget\BudgetCalendar;
use App\Services\Budget\Rollovers;
use App\Services\Insights\SpendingProfile;
use App\Services\Planning\EmergencyFund;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;

/**
 * Finansal sağlık puanı, 0–100 (ADR 0061; kurallar config/financial_health.php).
 *
 * Her bileşen kendi sorusunu ölçer ki aynı risk iki kez cezalandırılmasın:
 * nakit akışı "giren para çıkanı karşıladı mı" (kredi anaparası dahil), borç
 * yükü "taksitler gelirin ne kadarı", birikim oranı "tüketimden ne kaldı"
 * (anapara hariç: borç kapatmak birikimi azaltmaz).
 *
 * Hesaplanamayan bileşen null'dır, sıfır değildir; ağırlığı toplamdan düşer.
 *
 * @phpstan-import-type Bucket from SpendingProfile
 *
 * @phpstan-type Component array{weight: int, score: int|null, reason: string|null, figures: array<string, int>}
 */
final class FinancialHealth
{
    public const NO_RECORDS = 'no_records';

    public const NO_INCOME = 'no_income';

    public const NO_EXPENSE_CLASS = 'no_expense_class';

    public const NO_BUDGET = 'no_budget';

    public const FEW_PAYMENTS = 'few_payments';

    public function __construct(
        private SpendingProfile $profile,
        private EmergencyFund $fund,
        private PaymentRegularity $payments,
        private BudgetRepositoryInterface $budgets,
        private BudgetCalendar $calendar,
        private Rollovers $rollovers,
    ) {}

    /**
     * @param  array<string, Bucket>|null  $months  Aynı istekte daha önce okunduysa (son 12 tam ay ve bu ay).
     * @param  array<string, mixed>|null  $fund  EmergencyFund::for sonucu.
     * @return array{version: int, currency: string, score: int|null, coverage: int, irregular: bool, months: int, components: array<string, Component>, strengths: list<string>, risks: list<string>, suggestions: list<string>}
     */
    public function for(int $userId, string $currency, CarbonImmutable $today, ?array $months = null, ?array $fund = null): array
    {
        return SharedReads::block(fn () => $this->build($userId, $currency, $today->startOfDay(), $months, $fund));
    }

    /**
     * @param  array<string, Bucket>|null  $months
     * @param  array<string, mixed>|null  $fund
     * @return array{version: int, currency: string, score: int|null, coverage: int, irregular: bool, months: int, components: array<string, Component>, strengths: list<string>, risks: list<string>, suggestions: list<string>}
     */
    private function build(int $userId, string $currency, CarbonImmutable $today, ?array $months, ?array $fund): array
    {
        $months ??= $this->profile->months($userId, $currency, $today->startOfMonth()->subMonths(EmergencyFund::HISTORY_MONTHS), $today);
        $fund ??= $this->fund->for($userId, $currency, $today, $months);
        unset($months[$today->format('Y-m')]);
        $recorded = SpendingProfile::recorded($months);

        $incomes = array_column(array_slice($recorded, -EmergencyFund::AVERAGE_MONTHS), 'income');
        $irregular = count($incomes) >= 3 && min($incomes) * 2 < max($incomes);
        $window = array_slice($recorded, -config('financial_health.months.'.($irregular ? 'irregular' : 'regular')));
        $enough = count($window) >= config('financial_health.min_months');

        $scores = [
            'cash_flow' => $enough ? $this->cashFlow($window, $irregular) : self::missing(self::NO_RECORDS),
            'debt_load' => $enough ? $this->debtLoad($userId, $currency, $window, (int) $fund['loans_minor'], $today) : self::missing(self::NO_RECORDS),
            'emergency_fund' => $this->emergencyFund($fund),
            'savings_rate' => $enough ? $this->savingsRate($window) : self::missing(self::NO_RECORDS),
            'budget_discipline' => $this->budgetDiscipline($userId, $currency, $today),
            'payment_regularity' => $this->paymentRegularity($userId, $currency, $today),
        ];

        $components = [];
        $coverage = $sum = 0;
        foreach (config('financial_health.weights') as $key => $weight) {
            $components[$key] = ['weight' => $weight, ...$scores[$key]];
            if ($scores[$key]['score'] !== null) {
                $coverage += $weight;
                $sum += $weight * $scores[$key]['score'];
            }
        }
        $known = array_filter($components, fn (array $c) => $c['score'] !== null);
        $strong = array_filter($known, fn (array $c) => $c['score'] >= config('financial_health.strong_from'));
        // Öneri sırası: toplam puana en çok katacak olan önce.
        $weak = array_diff_key($known, $strong);
        uasort($weak, fn (array $a, array $b) => $b['weight'] * (100 - $b['score']) <=> $a['weight'] * (100 - $a['score']));

        return [
            'version' => (int) config('financial_health.version'),
            'currency' => $currency,
            'score' => $coverage >= config('financial_health.min_coverage') ? intdiv($sum + intdiv($coverage, 2), $coverage) : null,
            'coverage' => $coverage,
            'irregular' => $irregular,
            'months' => count($window),
            'components' => $components,
            'strengths' => array_keys($strong),
            'risks' => array_keys(array_filter($weak, fn (array $c) => $c['score'] < config('financial_health.weak_below'))),
            'suggestions' => array_slice(array_keys($weak), 0, 3),
        ];
    }

    /** İki uç arasında doğrusal puan; uçlar ters sırada da olabilir. */
    private static function scale(int $value, string $name): int
    {
        [$zero, $full] = config('financial_health.scales.'.$name);

        return max(0, min(100, intdiv(($value - $zero) * 100, $full - $zero)));
    }

    /** @return array{score: null, reason: string, figures: array<string, int>} */
    private static function missing(string $reason): array
    {
        return ['score' => null, 'reason' => $reason, 'figures' => []];
    }

    /**
     * @param  array<string, int>  $figures
     * @return array{score: int, reason: null, figures: array<string, int>}
     */
    private static function scored(int $score, array $figures): array
    {
        return ['score' => $score, 'reason' => null, 'figures' => $figures];
    }

    /**
     * Düzenli gelirde ayların ortalaması; düzensizde dönemin toplamı (gelirsiz
     * ay tek başına ceza değildir).
     *
     * @param  array<string, Bucket>  $window
     * @return array{score: int|null, reason: string|null, figures: array<string, int>}
     */
    private function cashFlow(array $window, bool $irregular): array
    {
        $in = array_sum(array_column($window, 'income'));
        $out = array_sum(array_column($window, 'expense')) + array_sum(array_column($window, 'principal'));
        if ($in === 0) {
            return self::missing(self::NO_INCOME);
        }
        $score = fn (int $income, int $spent): int => $spent <= 0 ? 100 : self::scale(intdiv($income * 10000, $spent), 'cash_flow');
        $monthly = array_map(fn (array $b) => $score($b['income'], $b['expense'] + $b['principal']), $window);

        return self::scored($irregular ? $score($in, $out) : intdiv(array_sum($monthly), count($monthly)), ['income' => intdiv($in, count($window)), 'out' => intdiv($out, count($window))]);
    }

    /**
     * Açık kredilerin taksidi ve kartlardaki taksitlerin bir ayda düşecek
     * bölümü. Borcu olmayan için gelir gerekmez.
     *
     * @param  array<string, Bucket>  $window
     * @return array{score: int|null, reason: string|null, figures: array<string, int>}
     */
    private function debtLoad(int $userId, string $currency, array $window, int $loans, CarbonImmutable $today): array
    {
        $cards = 0;
        foreach (InstallmentPlan::activeOf($userId)->where('currency', $currency) as $plan) {
            foreach ($plan->pendingInstallments($today->addMonthNoOverflow()) as $item) {
                $cards += $item['amount']->minor;
            }
        }
        $income = intdiv(array_sum(array_column($window, 'income')), count($window));
        $due = $loans + $cards;
        if ($due === 0) {
            return self::scored(100, ['payments' => 0, 'percent' => 0]);
        }

        return $income === 0 ? self::missing(self::NO_INCOME) : self::scored(
            self::scale(intdiv($due * 10000, $income), 'debt_load'),
            ['payments' => $due, 'percent' => intdiv($due * 100, $income)],
        );
    }

    /**
     * Kullanıcının seçtiği hedef ay sayısı puanı değiştirmez.
     *
     * @param  array<string, mixed>  $fund
     * @return array{score: int|null, reason: string|null, figures: array<string, int>}
     */
    private function emergencyFund(array $fund): array
    {
        if ($fund['status'] !== 'ok') {
            return self::missing(self::NO_EXPENSE_CLASS);
        }

        return self::scored(
            min(100, intdiv($fund['fund_minor'] * 100, $fund['need_minor'] * config('financial_health.emergency_months'))),
            ['fund' => $fund['fund_minor'], 'months' => $fund['covered']['months'], 'days' => $fund['covered']['days']],
        );
    }

    /**
     * @param  array<string, Bucket>  $window
     * @return array{score: int|null, reason: string|null, figures: array<string, int>}
     */
    private function savingsRate(array $window): array
    {
        $income = array_sum(array_column($window, 'income'));
        $left = $income - array_sum(array_column($window, 'expense'));

        return $income === 0 ? self::missing(self::NO_INCOME) : self::scored(
            self::scale(intdiv($left * 10000, $income), 'savings_rate'),
            ['left' => intdiv($left, count($window)), 'percent' => min(100, intdiv($left * 100, $income))],
        );
    }

    /** @return array{score: int|null, reason: string|null, figures: array<string, int>} Kapanmış son dönemlerin bütçeleri, devirlerle. */
    private function budgetDiscipline(int $userId, string $currency, CarbonImmutable $today): array
    {
        $periods = $this->calendar->for($userId);
        $current = CarbonImmutable::parse($periods->containing($today)->month.'-01');
        $from = $current->subMonths(config('financial_health.budget_periods'))->format('Y-m');
        $budgets = Budget::recentOf($userId)->where('currency', $currency)->filter(fn (Budget $b) => $b->period() >= $from && $b->period() < $current->format('Y-m'));
        if ($budgets->isEmpty()) {
            return self::missing(self::NO_BUDGET);
        }
        $spent = $this->budgets->getSpentMinorForBudgets($userId, $budgets);
        $carries = $this->rollovers->carries($userId, $budgets, $periods, $spent);
        $sum = $kept = 0;
        foreach ($budgets as $budget) {
            $limit = $budget->amount->minor + ($carries[$budget->id]->minor ?? 0);
            $used = $spent[$budget->id] ?? 0;
            $score = $used <= $limit ? 100 : ($limit <= 0 ? 0 : self::scale(intdiv($used * 10000, $limit), 'budget_overrun'));
            $sum += $score;
            $kept += $used <= $limit ? 1 : 0;
        }

        return self::scored(intdiv($sum, $budgets->count()), ['kept' => $kept, 'total' => $budgets->count()]);
    }

    /** @return array{score: int|null, reason: string|null, figures: array<string, int>} */
    private function paymentRegularity(int $userId, string $currency, CarbonImmutable $today): array
    {
        $rules = config('financial_health.payments');
        $count = $this->payments->count($userId, $currency, $today, $rules['days'], $rules['grace_days']);

        return $count['total'] < $rules['min_count'] ? self::missing(self::FEW_PAYMENTS) : self::scored(intdiv($count['on_time'] * 100, $count['total']), $count);
    }
}
