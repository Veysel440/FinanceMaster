<?php

namespace App\View;

use App\Domain\Insight\InsightType;
use App\Models\Category;
use App\Models\FinancialInsight;
use App\Models\Goal;
use App\Models\RecurringRule;
use Carbon\CarbonImmutable;

/**
 * İçgörünün metni, gösterildiği anda ve o andaki dilde. Gizlilik modunda
 * tutar, oran ve bakiye gizlenir. Kişi adı hiçbir içgörüde yoktur.
 */
final class InsightText
{
    private const AMOUNTS = ['amount', 'average', 'spent', 'limit', 'needed', 'yearly'];

    /**
     * @param  iterable<FinancialInsight>  $insights  Aynı kullanıcının.
     * @return array<int, array{title: string, body: string, basis: string, action: string, url: string}> içgörü kimliği => metinler
     */
    public static function for(iterable $insights, bool $masked = false): array
    {
        $ids = ['category' => [], 'rule' => [], 'goal' => []];
        $userId = 0;
        foreach ($insights as $i) {
            $userId = (int) $i->user_id;
            $kind = self::subjectKind($i->type);
            if ($kind !== null) {
                $ids[$kind][] = (int) $i->subject;
            }
        }
        $names = [
            'category' => Category::namesFor($userId, $ids['category']),
            'rule' => $ids['rule'] === [] ? [] : RecurringRule::with('category:id,name')->whereIn('id', $ids['rule'])->get()->mapWithKeys(fn (RecurringRule $r) => [$r->id => $r->description ?: (string) $r->category?->name])->all(),
            'goal' => $ids['goal'] === [] ? [] : Goal::whereIn('id', $ids['goal'])->pluck('title', 'id')->all(),
        ];

        $texts = [];
        foreach ($insights as $i) {
            $kind = self::subjectKind($i->type);
            $texts[$i->id] = self::text($i, $kind === null ? '' : (string) ($names[$kind][(int) $i->subject] ?? __('insights.removed')), $masked);
        }

        return $texts;
    }

    /** @return array{title: string, body: string, basis: string, action: string, url: string} */
    private static function text(FinancialInsight $i, string $name, bool $masked): array
    {
        $locale = app()->getLocale();
        $money = fn (int $minor) => MoneyFormatter::format($minor, $i->currency, $locale, $masked, absolute: true);
        $values = ['name' => $name, 'difference' => $money((int) $i->amount_minor), 'balance' => MoneyFormatter::format((int) $i->amount_minor, $i->currency, $locale, $masked), 'month' => self::month($i->period, $locale)];
        foreach ($i->data as $key => $value) {
            $values[$key] = match (true) {
                in_array($key, self::AMOUNTS, true) => $money((int) $value),
                in_array($key, ['date', 'lowest_on'], true) => CarbonImmutable::parse((string) $value)->locale($locale)->translatedFormat('j F'),
                is_bool($value) => '',
                default => $masked && $key !== 'count' ? '•••' : (string) $value,
            };
        }
        $key = 'insights.type.'.$i->type->value;
        $variant = match (true) {
            ($i->data['exceeded'] ?? false) === true => 'bodyExceeded',
            ($i->data['below_zero'] ?? false) === true => 'bodyBelowZero',
            default => 'body',
        };
        $count = (int) ($i->data['count'] ?? 1);

        return [
            'title' => __($key.($variant === 'bodyExceeded' ? '.titleExceeded' : '.title'), $values),
            'body' => trans_choice($key.'.'.$variant, $count, $values),
            'basis' => __($key.'.basis', $values),
            'action' => __($key.'.action'),
            'url' => self::url($i),
        ];
    }

    /** Aylık dönemin adı; hafta, çeyrek ve yıl kendi metninde geçmez. */
    private static function month(string $period, string $locale): string
    {
        return preg_match('/^\d{4}-\d{2}$/', $period) === 1 ? CarbonImmutable::createFromFormat('!Y-m', $period)->locale($locale)->translatedFormat('F') : $period;
    }

    private static function subjectKind(InsightType $type): ?string
    {
        return match ($type) {
            InsightType::CategoryIncrease, InsightType::BudgetFast, InsightType::SavingOpportunity => 'category',
            InsightType::SubscriptionPrice => 'rule',
            InsightType::GoalAtRisk => 'goal',
            default => null,
        };
    }

    /** Uygulama içi yol; adreste tutar yoktur. */
    private static function url(FinancialInsight $i): string
    {
        return match ($i->type) {
            InsightType::CategoryIncrease, InsightType::OptionalIncrease, InsightType::IncomeDrop => route('reports.index', [], false),
            InsightType::MandatoryRatio => route('expense-classes.index', [], false),
            InsightType::SavingsRate => route('spending-plan.index', [], false),
            InsightType::SeasonalPeak, InsightType::CashShortfall => route('cashflow.index', [], false),
            InsightType::HeavyWeek => route('calendar.index', [], false),
            InsightType::BudgetFast => route('budgets.index', [], false),
            InsightType::GoalAtRisk => route('goals.index', [], false),
            InsightType::DebtLoad => route('debts.index', [], false),
            InsightType::FundShrinking => route('emergency-fund.index', [], false),
            InsightType::SubscriptionPrice, InsightType::SubscriptionYearly => route('subscriptions.index', [], false),
            InsightType::NewRegular => route('recurring.index', [], false),
            InsightType::SavingOpportunity => route('scenarios.index', ['sablon' => 'cut_spending'], false),
        };
    }
}
