<?php

namespace App\Services\Planning;

use App\Domain\Budget\BudgetPeriods;
use App\Models\Account;
use App\Models\RecurringRule;
use App\Models\SpendingPlanSetting;
use App\Services\Budget\PaydayDetector;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Sonraki gelir günü ve planın süresi (ADR 0059). Sıra: elle girilen tarih,
 * kullanıcının düzenli geliri, gelir geçmişinden bulunan maaş günü (öneri).
 * Hiçbiri yoksa null: süre kullanıcıya sorulur. Bütçe başlangıç günü kullanılmaz.
 */
final class NextIncome
{
    public function __construct(private PaydayDetector $detector) {}

    /** @return array{source: 'date'|'rule'|'detected'|'period', payday: CarbonImmutable|null, days: int, title: string|null, rule_id: int|null}|null */
    public function find(int $userId, SpendingPlanSetting $settings, CarbonImmutable $today): ?array
    {
        if ($settings->source === 'period' && $settings->period_days !== null) {
            return ['source' => 'period', 'payday' => null, 'days' => $settings->period_days, 'title' => null, 'rule_id' => null];
        }
        // Saat dilimleri karışmasın: gün, bugünün dilimindeki gece yarısıdır.
        $at = fn (string $date) => CarbonImmutable::parse($date, $today->getTimezone())->startOfDay();
        $found = fn (string $source, CarbonImmutable $payday, ?string $title = null, ?int $ruleId = null) => [
            'source' => $source, 'payday' => $payday, 'days' => (int) round($today->diffInDays($payday)), 'title' => $title, 'rule_id' => $ruleId,
        ];

        // Geçmiş tarih kullanılmaz; sıradaki kaynağa düşülür.
        if ($settings->source === 'date' && $settings->payday !== null && $settings->payday->toDateString() > $today->toDateString()) {
            return $found('date', $at($settings->payday->toDateString()));
        }

        $rules = $this->incomeRules($userId, (string) $settings->currency);
        if ($settings->source === 'rule') {
            $rules = $rules->sortBy(fn (RecurringRule $r) => $r->id === $settings->recurring_rule_id ? 0 : 1);
        }
        foreach ($rules as $rule) {
            $next = $this->nextAfter($rule, $today);
            if ($next !== null) {
                return $found('rule', $at($next->toDateString()), $rule->description ?: (string) $rule->category?->name, $rule->id);
            }
        }

        $payday = $this->detector->detect($userId, (string) $settings->currency, $today);
        if ($payday !== null) {
            $periods = new BudgetPeriods($payday['day'], $payday['shift']);
            for ($month = $today->startOfMonth(); ; $month = $month->addMonth()) {
                $start = $periods->startOf($month->format('Y-m'));
                if ($start > $today->toDateString()) {
                    return $found('detected', $at($start));
                }
            }
        }

        return null;
    }

    /** @return Collection<int, RecurringRule> Süren haftalık ve aylık gelirler, büyükten küçüğe. */
    public function incomeRules(int $userId, string $currency): Collection
    {
        return RecurringRule::allOf($userId)->where('type', 'income')->where('currency', $currency)
            ->whereIn('frequency', ['weekly', 'monthly'])->whereNull('paused_at')->whereNotNull('next_run_on')
            ->whereIn('account_id', Account::activeOf($userId)->modelKeys())
            ->sortBy([['amount_minor', 'desc'], ['id', 'asc']])->values();
    }

    /** Bugünden sonraki ilk tekrar; plan süresinden uzaksa null. */
    private function nextAfter(RecurringRule $rule, CarbonImmutable $today): ?CarbonImmutable
    {
        foreach ($rule->pendingOccurrencesUntil($today->addDays(SpendingPlanSetting::MAX_DAYS)) as $date) {
            if ($date->toDateString() > $today->toDateString()) {
                return $date;
            }
        }

        return null;
    }
}
