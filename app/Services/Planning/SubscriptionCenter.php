<?php

namespace App\Services\Planning;

use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Models\SubscriptionDetail;
use App\Models\Transaction;
use App\Services\Insights\SpendingAnomalies;
use App\Services\Insights\SpendingProfile;
use Carbon\CarbonImmutable;

/**
 * Abonelik merkezi (ADR 0063): Subscriptions'ın kuralları ve toplamları üstüne
 * gelire oran, dağılım, yenilemeler, iptaller ve fatura eşleşmeleri.
 *
 * Beklenen tasarruf (kapatılırsa) ile gerçekleşen tasarruf (iptalden sonra
 * gelmeyen ödemeler) ayrı sayılardır ve toplanmaz.
 *
 * @phpstan-type Item array{rule: RecurringRule, monthly: int, yearly: int, prices: list<array{date: string, minor: int}>, raised: array{minor: int, date: string, yearly_extra: int}|null}
 * @phpstan-type Charge array{id: int, date: string, minor: int}
 */
final class SubscriptionCenter
{
    /** Yaklaşan yenilemeler (gün). */
    public const RENEWAL_DAYS = 30;

    /** Gelir ortalaması için ay. */
    private const INCOME_MONTHS = 6;

    /** İptalden sonra aranan gider sayısı; ötesi için iptal zaten eskidir. */
    private const MAX_SCANNED = 3000;

    public function __construct(private SpendingProfile $profile) {}

    /**
     * @return array{
     *     items: list<Item>,
     *     totals: array<string, array{monthly: int, yearly: int, count: int, income_percent: int|null, unused_yearly: int, cancelled_yearly: int, realised: int, categories: list<array{name: string, yearly: int, percent: int}>}>,
     *     renewals: list<array{rule: RecurringRule, date: string}>,
     *     trials: list<RecurringRule>,
     *     cancelled: list<array{rule: RecurringRule, detail: SubscriptionDetail, yearly: int, realised: int, charges: list<Charge>}>,
     *     matches: list<array{rule: RecurringRule, due_on: string, transaction: Transaction}>
     * }
     */
    public function build(int $userId, CarbonImmutable $today): array
    {
        $today = $today->startOfDay();
        $subscriptions = Subscriptions::of($userId);
        $totals = [];
        $renewals = $trials = [];
        $cancelled = array_values(array_filter($subscriptions['items'], fn (array $i) => $i['rule']->isPaused() && $i['rule']->detail?->cancelled_on !== null));

        foreach ($subscriptions['items'] as $item) {
            $rule = $item['rule'];
            if ($rule->isPaused()) {
                continue;
            }
            $total = &$totals[$rule->currency];
            $total ??= $this->emptyTotal();
            $total['monthly'] += $item['monthly'];
            $total['yearly'] += $item['yearly'];
            $total['count']++;
            $total['unused_yearly'] += $rule->detail?->usage === 'unused' ? $item['yearly'] : 0;
            $name = (string) ($rule->category->name ?? '—');
            $total['categories'][$name] = ($total['categories'][$name] ?? 0) + $item['yearly'];
            unset($total);
            foreach ($rule->pendingOccurrencesUntil($today->addDays(self::RENEWAL_DAYS), 10) as $date) {
                if ($date >= $today) {
                    $renewals[] = ['rule' => $rule, 'date' => $date->toDateString()];
                }
            }
            if ($rule->detail?->trial_ends_on !== null && $rule->detail->trial_ends_on >= $today) {
                $trials[] = $rule;
            }
        }
        usort($renewals, fn (array $a, array $b) => [$a['date'], $a['rule']->id] <=> [$b['date'], $b['rule']->id]);
        usort($trials, fn (RecurringRule $a, RecurringRule $b) => $a->detail?->trial_ends_on <=> $b->detail?->trial_ends_on);

        $ended = $this->cancelled($userId, $cancelled, $today);
        foreach ($ended as $row) {
            $currency = $row['rule']->currency;
            $totals[$currency] ??= $this->emptyTotal();
            $totals[$currency]['cancelled_yearly'] += $row['yearly'];
            $totals[$currency]['realised'] += $row['realised'];
        }
        ksort($totals);
        $out = [];
        foreach ($totals as $currency => $total) {
            arsort($total['categories']);
            $yearly = $total['yearly'];
            $out[$currency] = [...$total,
                'income_percent' => $this->incomePercent($userId, $currency, $yearly, $today),
                'categories' => array_map(fn (string $name, int $sum) => ['name' => $name, 'yearly' => $sum, 'percent' => $yearly > 0 ? intdiv($sum * 100, $yearly) : 0], array_keys($total['categories']), $total['categories']),
            ];
        }

        return ['items' => $subscriptions['items'], 'totals' => $out, 'renewals' => $renewals, 'trials' => $trials, 'cancelled' => $ended, 'matches' => $this->matches($userId)];
    }

    /** @return array{monthly: int, yearly: int, count: int, unused_yearly: int, cancelled_yearly: int, realised: int, categories: array<string, int>} */
    private function emptyTotal(): array
    {
        return ['monthly' => 0, 'yearly' => 0, 'count' => 0, 'unused_yearly' => 0, 'cancelled_yearly' => 0, 'realised' => 0, 'categories' => []];
    }

    /** Yıllık yükün, kayıtlı ayların ortalama gelirine oranı; gelir yoksa bilinmez. */
    private function incomePercent(int $userId, string $currency, int $yearly, CarbonImmutable $today): ?int
    {
        $months = SpendingProfile::recorded($this->profile->months($userId, $currency, $today->startOfMonth()->subMonths(self::INCOME_MONTHS), $today->startOfMonth()->subDay()));
        $income = $months === [] ? 0 : intdiv(array_sum(array_column($months, 'income')) * 12, count($months));

        return $income > 0 ? intdiv($yearly * 100, $income) : null;
    }

    /**
     * İptal edilenler: gelmeyen ödemelerin toplamı ve iptalden sonra aynı işyerinden
     * çekilmiş görünen giderler. Eşleşme için hem ad hem yakın tutar gerekir.
     *
     * @param  list<Item>  $items
     * @return list<array{rule: RecurringRule, detail: SubscriptionDetail, yearly: int, realised: int, charges: list<Charge>}>
     */
    private function cancelled(int $userId, array $items, CarbonImmutable $today): array
    {
        if ($items === []) {
            return [];
        }
        $since = min(array_map(fn (array $i) => (string) $i['rule']->detail?->cancelled_on?->toDateString(), $items));
        $expenses = Transaction::where('user_id', $userId)->where('type', 'expense')->whereNotNull('description')
            ->where('date', '>', $since)->where('date', '<=', $today->toDateString())->tap(fn ($q) => Transaction::standing($q->getQuery()))->orderByDesc('date')->limit(self::MAX_SCANNED)
            ->toBase()->get(['id', 'date', 'amount_minor', 'currency', 'description', 'recurring_rule_id']);

        $out = [];
        foreach ($items as $item) {
            $rule = $item['rule'];
            $detail = $rule->detail;
            if ($detail === null || $detail->cancelled_on === null) {
                continue;
            }
            $on = $detail->cancelled_on->toDateString();
            $charges = [];
            foreach ($expenses as $e) {
                // Başka kurala bağlı ödeme o kuralındır.
                if (($e->recurring_rule_id === null || (int) $e->recurring_rule_id === $rule->id) && substr((string) $e->date, 0, 10) > $on && $e->currency === $rule->currency && $rule->description !== null
                    && RecurringMatcher::nearAmount((int) $e->amount_minor, $rule->amount->minor) && RecurringMatcher::sameText((string) $e->description, $rule->description)) {
                    $charges[] = ['id' => (int) $e->id, 'date' => substr((string) $e->date, 0, 10), 'minor' => (int) $e->amount_minor];
                }
            }
            $missed = count(array_filter($rule->pendingOccurrencesUntil($today), fn (CarbonImmutable $d) => $d->toDateString() > $on));
            $out[] = ['rule' => $rule, 'detail' => $detail, 'yearly' => $item['yearly'], 'realised' => max(0, $missed * $rule->amount->minor - array_sum(array_column($charges, 'minor'))), 'charges' => $charges];
        }

        return $out;
    }

    /**
     * Bekleyen fatura ile kullanıcının elle yazdığı aynı ödeme. Yalnızca öneridir;
     * bağı kullanıcı onaylar (SettleOccurrence::link).
     *
     * @return list<array{rule: RecurringRule, due_on: string, transaction: Transaction}>
     */
    private function matches(int $userId): array
    {
        $pending = RecurringPending::open($userId)->get()->filter(fn (RecurringPending $p) => $p->rule?->type === 'expense')->values();
        if ($pending->isEmpty()) {
            return [];
        }
        $days = $pending->map(fn (RecurringPending $p) => $p->due_on->toDateString());
        $transactions = Transaction::where('user_id', $userId)->whereNull('recurring_rule_id')->whereNull('installment_plan_id')->whereIn('source', SpendingAnomalies::SOURCES)
            ->whereIn('account_id', $pending->map(fn (RecurringPending $p) => $p->rule->account_id)->unique()->all())
            ->whereBetween('date', [CarbonImmutable::parse($days->min())->subDays(RecurringMatcher::DAYS)->toDateString(), CarbonImmutable::parse($days->max())->addDays(RecurringMatcher::DAYS)->toDateString()])
            ->tap(fn ($q) => Transaction::standing($q->getQuery()))
            ->orderByDesc('date')->limit(self::MAX_SCANNED)->get();
        $lines = $transactions->map(fn (Transaction $t) => ['account_id' => (int) $t->account_id, 'type' => (string) $t->type, 'date' => CarbonImmutable::parse($t->date)->toDateString(), 'minor' => $t->amount->minor, 'texts' => [$t->description]])->all();
        $records = $pending->map(fn (RecurringPending $p) => ['account_id' => (int) $p->rule->account_id, 'type' => (string) $p->rule->type, 'date' => $p->due_on->toDateString(), 'minor' => $p->rule->amount->minor, 'text' => $p->rule->description ?: $p->rule->category?->name, 'varies' => true])->all();

        $out = [];
        foreach (RecurringMatcher::match($lines, $records) as $line => $match) {
            $p = $pending[$match['record']];
            $out[] = ['rule' => $p->rule, 'due_on' => $p->due_on->toDateString(), 'transaction' => $transactions[$line]];
        }

        return $out;
    }
}
