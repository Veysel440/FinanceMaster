<?php

namespace App\Services\Planning;

use App\Domain\Money\Currency;
use App\Models\Account;
use App\Models\EmergencyFundSetting;
use App\Models\Goal;
use App\Models\Loan;
use App\Services\AccountService;
use App\Services\Goals\PlannedSavings;
use App\Services\Insights\SpendingProfile;
use App\Services\Portfolio\Asset;
use App\Services\Portfolio\Portfolio;
use App\Services\Stocks\StockPortfolio;
use Carbon\CarbonImmutable;

/**
 * Acil durum fonu: gelir kesilirse zorunlu giderler kaç ay karşılanır? (ADR 0060)
 *
 * Aylık ihtiyaç = zorunlu yaşam gideri (son 6 kayıtlı tam ayın ortalaması) +
 * açık kredilerin aylık taksidi. Fon yalnızca seçilen hesapların artı bakiyesi,
 * seçilen portföy varlıkları ve elle yazılan birikimdir; hedef katkıları ayrıca
 * eklenmez, çünkü para zaten hesaptadır.
 *
 * @phpstan-import-type Bucket from SpendingProfile
 */
final class EmergencyFund
{
    /** Ortalaması alınan son tam aylar. */
    public const AVERAGE_MONTHS = 6;

    /** Giderin seyri için gösterilen aylar. */
    public const HISTORY_MONTHS = 12;

    /** Bundan uzak bir tarih anlamlı değildir. */
    private const MAX_MONTHS_AHEAD = 600;

    public function __construct(
        private SpendingProfile $profile,
        private PlanningAccounts $accounts,
        private AccountService $balances,
        private Portfolio $portfolio,
        private StockPortfolio $stocks,
        private PlannedSavings $plannedSavings,
    ) {}

    public static function settings(int $userId, string $currency): EmergencyFundSetting
    {
        return EmergencyFundSetting::where('user_id', $userId)->where('currency', $currency)->first()
            ?? new EmergencyFundSetting(['user_id' => $userId, 'currency' => $currency]);
    }

    /**
     * @param  array<string, Bucket>|null  $months  SpendingProfile::months sonucu; aynı istekte ikinci kez okunmasın diye.
     * @return array<string, mixed>
     */
    public function for(int $userId, string $currency, CarbonImmutable $today, ?array $months = null): array
    {
        $today = $today->startOfDay();
        $settings = self::settings($userId, $currency);
        $months ??= $this->profile->months($userId, $currency, $today->startOfMonth()->subMonths(self::HISTORY_MONTHS), $today);
        $expense = $this->expense($months, $settings, $today);
        $loans = (int) Loan::openOf($userId)->where('currency', $currency)->sum('installment_minor');

        $candidates = $this->accounts->candidates($userId, $currency);
        $this->balances->attachBalances($candidates);
        $selected = $this->accounts->selected($userId, PlanningAccounts::EMERGENCY, $candidates);
        // Eksideki hesap (KMH) fon değildir; diğer hesapların parasını da azaltmaz.
        $cash = array_sum($candidates->whereIn('id', $selected)->map(fn (Account $a) => max(0, (int) $a->balance?->minor))->all());
        $chosen = $settings->assets ?? [];
        $counted = $chosen === [] ? [] : array_filter($this->assets($userId, $currency, $today), fn (Asset $a) => in_array($a->symbol, $chosen, true));
        $invested = array_sum(array_map(fn (Asset $a) => $a->value(), $counted));
        $fund = $cash + $invested + (int) $settings->extra_minor;

        $result = [
            'currency' => $currency,
            'settings' => $settings,
            'accounts' => $candidates,
            'account_ids' => $selected,
            'goal' => $settings->goal_id === null ? null : Goal::where('user_id', $userId)->whereNull('archived_at')->find($settings->goal_id),
            'fund_minor' => $fund,
            'cash_minor' => $cash,
            'invested_minor' => $invested,
            'extra_minor' => (int) $settings->extra_minor,
            // Altın, döviz ve hisse fiyatla değişir; bugün bozdurulsa ele geçecek tutar yaklaşıktır.
            'approximate' => $invested > 0,
            'expense' => $expense,
            'loans_minor' => $loans,
            'target_months' => $settings->target_months,
        ];
        // Zorunlu gider bilinmeden "sonsuz ay" ya da sıfır hedef gösterilmez.
        if ($expense['minor'] === null) {
            return [...$result, 'status' => 'needs_expense'];
        }

        $need = $expense['minor'] + $loans;
        $target = $need * $settings->target_months;
        $missing = max(0, $target - $fund);
        $monthly = $settings->monthly_minor ?? $this->plannedMonthly($userId, $currency, $selected, $today);
        $wait = $missing === 0 ? 0 : ($monthly > 0 ? intdiv($missing + $monthly - 1, $monthly) : null);

        return [
            ...$result,
            'status' => 'ok',
            'need_minor' => $need,
            'target_minor' => $target,
            'missing_minor' => $missing,
            'percent' => min(100, intdiv($fund * 100, $target)),
            'covered' => self::covered($fund, $need),
            'monthly_minor' => $monthly,
            'monthly_source' => $settings->monthly_minor !== null ? 'manual' : 'autosave',
            'reached_on' => $wait === null || $wait > self::MAX_MONTHS_AHEAD ? null : $today->addMonthsNoOverflow($wait),
            // Katkı sürerse fonun kaç aya yeteceği.
            'projection' => $monthly > 0 ? array_map(fn (int $n) => ['months' => $n, 'fund_minor' => $fund + $n * $monthly, 'covered' => self::covered($fund + $n * $monthly, $need)], [6, 12]) : [],
        ];
    }

    /** @return list<Asset> Fona sayılabilecek varlıklar: eldeki altın, döviz ve hisse. */
    public function assets(int $userId, string $currency, CarbonImmutable $today): array
    {
        return $currency !== Currency::TRY->value ? [] : array_values(array_filter(
            [...$this->portfolio->for($userId, [$today])['assets'], ...$this->stocks->for($userId, [$today])['assets']], fn (Asset $a) => $a->quantity() > 0,
        ));
    }

    /** @return array{months: int, days: int} Bir ay 30 gün sayılır. */
    public static function covered(int $fund, int $need): array
    {
        return ['months' => intdiv($fund, $need), 'days' => intdiv(($fund % $need) * 30, $need)];
    }

    /**
     * @param  array<string, Bucket>  $months
     * @return array{minor: int|null, source: 'manual'|'records'|'missing', months: int, unclassified_percent: int, history: array<string, int>, change: array{recent: int, before: int}|null}
     */
    private function expense(array $months, EmergencyFundSetting $settings, CarbonImmutable $today): array
    {
        unset($months[$today->format('Y-m')]);
        $recorded = array_slice(SpendingProfile::recorded($months), -self::HISTORY_MONTHS, preserve_keys: true);
        $history = array_map(SpendingProfile::living(...), $recorded);
        $average = fn (array $values): int => $values === [] ? 0 : intdiv(array_sum($values) + count($values) - 1, count($values));

        $used = array_slice($recorded, -self::AVERAGE_MONTHS, preserve_keys: true);
        $total = array_sum(array_column($used, 'expense')) - array_sum(array_column($used, 'interest'));
        $unclassified = array_sum(array_map(fn (array $b) => $b['classes']['unclassified'] - $b['unclassified_interest'], $used));
        $computed = $average(array_slice($history, -self::AVERAGE_MONTHS));
        $change = count($history) < 6 ? null : ['recent' => max(0, $average(array_slice($history, -3))), 'before' => max(0, $average(array_slice($history, -6, 3)))];
        $manual = $settings->expense_minor;

        return [
            'minor' => $manual ?? ($computed > 0 ? $computed : null),
            'source' => $manual !== null ? 'manual' : ($computed > 0 ? 'records' : 'missing'),
            'months' => count($used),
            'unclassified_percent' => $total > 0 ? max(0, min(100, intdiv($unclassified * 100, $total))) : 0,
            // Ortalama iadeleri de sayar; iadesi giderini geçen ay eksi gider olarak gösterilmez.
            'history' => array_map(fn (int $minor) => max(0, $minor), $history),
            // Son üç kayıtlı ay ile ondan önceki üç ay.
            'change' => $change,
        ];
    }

    /**
     * Otomatik birikim planlarının bir ayda fon hesaplarına taşıyacağı para.
     *
     * @param  list<int>  $accountIds
     */
    private function plannedMonthly(int $userId, string $currency, array $accountIds, CarbonImmutable $today): int
    {
        $sum = 0;
        $goals = [];
        foreach ($this->plannedSavings->until($userId, $currency, $today->addMonthNoOverflow(), $today) as $s) {
            // Plan başına bir ay: gecikmiş çalışma ikinci kez sayılmaz.
            if (in_array($s['to_account_id'], $accountIds, true) && ! in_array($s['from_account_id'], $accountIds, true) && ! isset($goals[$s['goal_id']])) {
                $goals[$s['goal_id']] = true;
                $sum += $s['amount_minor'];
            }
        }

        return $sum;
    }
}
