<?php

namespace App\Domain\Insight;

/** İçgörü türleri, aynı önem derecesinde gösterilme sırasıyla. */
enum InsightType: string
{
    case CashShortfall = 'cash_shortfall';
    case HeavyWeek = 'heavy_week';
    case IncomeDrop = 'income_drop';
    case BudgetFast = 'budget_fast';
    case GoalAtRisk = 'goal_at_risk';
    case DebtLoad = 'debt_load';
    case FundShrinking = 'fund_shrinking';
    case SavingsRate = 'savings_rate';
    case MandatoryRatio = 'mandatory_ratio';
    case CategoryIncrease = 'category_increase';
    case OptionalIncrease = 'optional_increase';
    case SubscriptionPrice = 'subscription_price';
    case NewRegular = 'new_regular';
    case SeasonalPeak = 'seasonal_peak';
    case SubscriptionYearly = 'subscription_yearly';
    case SavingOpportunity = 'saving_opportunity';

    public const SEVERITIES = ['info', 'low', 'medium', 'high'];

    /** Tercihlerde birlikte kapatılan gruplar. */
    public const GROUPS = ['spending', 'income', 'payments', 'planning', 'subscriptions', 'savings'];

    public function group(): string
    {
        return match ($this) {
            self::CategoryIncrease, self::OptionalIncrease, self::MandatoryRatio, self::SeasonalPeak => 'spending',
            self::IncomeDrop, self::SavingsRate => 'income',
            self::CashShortfall, self::HeavyWeek, self::DebtLoad => 'payments',
            self::BudgetFast, self::GoalAtRisk, self::FundShrinking => 'planning',
            self::SubscriptionPrice, self::SubscriptionYearly, self::NewRegular => 'subscriptions',
            self::SavingOpportunity => 'savings',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }

    /**
     * @param  list<string>  $groups
     * @return list<string>
     */
    public static function inGroups(array $groups): array
    {
        return array_values(array_map(fn (self $t) => $t->value, array_filter(self::cases(), fn (self $t) => in_array($t->group(), $groups, true))));
    }

    /** Önem önce gelir; aynı önemde türün sırası. */
    public function priority(string $severity): int
    {
        return (int) array_search($severity, self::SEVERITIES, true) * 100 + count(self::cases()) - (int) array_search($this, self::cases(), true);
    }
}
