<?php

namespace App\Services\Cards;

use App\Domain\Card\ImpliedRate;
use App\Domain\Card\InstallmentSchedule;
use App\Domain\Card\StatementCycle;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Services\Planning\CashflowForecast;
use App\Services\Planning\Scenarios\ScenarioSimulator;
use Carbon\CarbonImmutable;

/**
 * "Bunu taksitle alırsam ne olur?" (ADR 0042). Hiçbir şey kaydetmez.
 *
 * Taksit günleri ve tutarları gerçek planla aynı koddan (InstallmentSchedule),
 * bakiye çizgisi nakit akışı tahmininden gelir; CashTiming kart ödemelerini
 * son ödeme gününe taşır. Seçenekler aynı çizginin üstünde denenir: tahmin
 * bir kez çıkarılır.
 *
 * @phpstan-import-type Points from CashTiming
 *
 * @phpstan-type Option array{count: int, total: int, monthly: int, first: int, peak: array{month: string, minor: int}, ends_on: string, verdict: 'ok'|'tight'|'short'|'limit', lowest: array{date: string, minor: int}|null, first_negative: string|null}
 */
class InstallmentTrial
{
    /** Yan yana konan seçenekler; 1 = tek çekim. Seçilen taksit sayısı da eklenir. */
    public const OPTIONS = [1, 3, 6, 9, 12];

    /** Nakit çizgisi bu kadar ay ileri bakar. */
    public const CASH_MONTHS = 12;

    /** Alışveriş en çok bu kadar ay sonrası için denenir. */
    public const MAX_MONTHS_AHEAD = 6;

    public function __construct(
        private CardOverview $overview,
        private CashflowForecast $forecast,
    ) {}

    /**
     * @return array{
     *   currency: string,
     *   chosen: Option,
     *   options: list<Option>,
     *   months: list<array{month: string, current: int, added: int}>,
     *   peak_before: int,
     *   limit: array{available: int, after: int}|null,
     *   base: array{lowest: array{date: string, minor: int}, first_negative: string|null, verdict: 'ok'|'tight'|'short'},
     *   max_total: int|null,
     *   cash: array{price: int, extra: int, basis_points: int|null}|null,
     * }
     */
    public function run(Account $card, int $total, int $count, CarbonImmutable $purchase, ?int $cashPrice, CarbonImmutable $today): array
    {
        $today = $today->startOfDay();
        $userId = (int) $card->user_id;
        $currency = $card->opening_balance->currency;
        $cards = array_filter($this->overview->forUser($userId, $today)['cards'], fn (array $c) => $c['currency'] === $currency->value);
        $available = array_column($cards, 'available_minor', 'account_id')[$card->id] ?? null;

        $timing = new CashTiming($today);
        $points = $this->cashLine($userId, $cards, $currency->value, $timing, $today);
        $base = ScenarioSimulator::outlook($points);
        $current = $this->currentLoad(array_column($cards, 'account_id'), $today->format('Y-m'));

        $options = [];
        foreach (array_unique([...self::OPTIONS, $count]) as $n) {
            $price = $n === 1 ? ($cashPrice ?? $total) : $total;
            if ($price >= $n) {
                $options[$n] = $this->option(Money::ofMinor($price, $currency), $n, $purchase, $card->statementCycle(), $timing, $points, $current, $available);
            }
        }
        ksort($options);
        $chosen = $options[$count];

        return [
            'currency' => $currency->value,
            'chosen' => $chosen['result'],
            'options' => array_column($options, 'result'),
            'months' => $this->months($current, $chosen['load'], $today),
            'peak_before' => $current[$chosen['result']['peak']['month']] ?? 0,
            'limit' => $available === null ? null : ['available' => $available, 'after' => $available - $total],
            'base' => $base,
            'max_total' => $base['verdict'] === 'short' ? null : $this->maxTotal($points, $chosen['payments'], $count, $available),
            'cash' => $cashPrice === null ? null : [
                'price' => $cashPrice,
                'extra' => $total - $cashPrice,
                'basis_points' => ImpliedRate::monthlyBasisPoints($cashPrice, new InstallmentSchedule(Money::ofMinor($total, $currency), $count, $purchase, null)),
            ],
        ];
    }

    /**
     * Nakit akışı tahmini; kart borçları ve kart kalemleri son ödeme gününde çıkar.
     *
     * @param  array<int, array<string, mixed>>  $cards
     * @return Points
     */
    private function cashLine(int $userId, array $cards, string $currency, CashTiming $timing, CarbonImmutable $today): array
    {
        $days = (int) $today->diffInDays($today->addMonthsNoOverflow(self::CASH_MONTHS));
        $forecast = array_column($this->forecast->forecast($userId, $days, $today), null, 'currency')[$currency];

        $cycles = [];
        foreach ($cards as $c) {
            if ($c['last_statement'] === null) {
                continue;
            }
            $cycles[$c['account_id']] = new StatementCycle($c['statement_day'], $c['payment_due_days']);
            // Bugünkü borç: son ekstreden kalan onun, gerisi açık dönemin son ödeme gününde.
            $statement = min($c['debt_minor'], $c['last_statement']['remaining_minor']);
            $timing->defer($statement, 0, max(0, $c['last_statement']['days_left']));
            $timing->defer($c['debt_minor'] - $statement, 0, $timing->dueDay($cycles[$c['account_id']], $today));
        }

        $dayOf = array_flip(array_column($forecast['points'], 'date'));
        $dates = [];
        foreach ($forecast['items'] as $item) {
            $cycle = $cycles[$item['account_id'] ?? 0] ?? null;
            if ($cycle !== null) {
                $date = $dates[$item['date']] ??= CarbonImmutable::parse($item['date']);
                $timing->defer($item['type'] === 'expense' ? $item['amount_minor'] : -$item['amount_minor'], $dayOf[$item['date']], $timing->dueDay($cycle, $date));
            }
        }

        return $timing->apply($forecast['points']);
    }

    /**
     * Süren planların kartlara düşeceği aylar.
     *
     * @param  list<int>  $cardIds
     * @return array<string, int> "Y-m" → tutar
     */
    private function currentLoad(array $cardIds, string $thisMonth): array
    {
        $load = [];
        foreach (InstallmentPlan::whereIn('account_id', $cardIds)->where('status', InstallmentPlan::ACTIVE)->get() as $plan) {
            foreach ($plan->pendingInstallments() as $item) {
                // Vadesi geçmiş taksit gece görevinde bu ay yazılacaktır.
                $month = max($thisMonth, $item['date']->format('Y-m'));
                $load[$month] = ($load[$month] ?? 0) + $item['amount']->minor;
            }
        }

        return $load;
    }

    /**
     * @param  Points  $points
     * @param  array<string, int>  $current
     * @return array{result: Option, load: array<string, int>, payments: list<array{day: int, minor: int}>}
     */
    private function option(Money $total, int $count, CarbonImmutable $purchase, ?StatementCycle $cycle, CashTiming $timing, array $points, array $current, ?int $available): array
    {
        $schedule = $count === 1 ? null : new InstallmentSchedule($total, $count, $purchase, $cycle?->closingFor($purchase));
        $load = [];
        $payments = [];
        $last = $purchase;
        for ($n = 1; $n <= $count; $n++) {
            $last = $schedule?->date($n) ?? $purchase;
            $minor = $schedule?->amount($n)->minor ?? $total->minor;
            $month = $last->format('Y-m');
            $load[$month] = ($load[$month] ?? 0) + $minor;
            $payments[] = ['day' => $timing->dueDay($cycle, $last), 'minor' => $minor];
        }

        $peak = ['month' => array_key_first($load), 'minor' => 0];
        foreach ($load as $month => $minor) {
            $sum = $minor + ($current[$month] ?? 0);
            if ($sum > $peak['minor']) {
                $peak = ['month' => $month, 'minor' => $sum];
            }
        }

        $outlook = ScenarioSimulator::outlook(CashTiming::pay($points, $payments));

        return [
            'result' => [
                'count' => $count,
                'total' => $total->minor,
                'monthly' => $payments[$count - 1]['minor'],
                'first' => $payments[0]['minor'],
                'peak' => $peak,
                'ends_on' => $last->toDateString(),
                'verdict' => $available !== null && $total->minor > $available ? 'limit' : $outlook['verdict'],
                'lowest' => $outlook['lowest'],
                'first_negative' => $outlook['first_negative'],
            ],
            'load' => $load,
            'payments' => $payments,
        ];
    }

    /**
     * Beklenen çizgiyi eksiye düşürmeyen ve limite sığan en büyük toplam tutar:
     * g gününe kadar n(g) taksit ödenmişse aylık en çok min ⌊çizgi(g) / n(g)⌋.
     *
     * @param  Points  $points
     * @param  list<array{day: int, minor: int}>  $payments
     */
    private function maxTotal(array $points, array $payments, int $count, ?int $available): ?int
    {
        $onDay = array_count_values(array_column($payments, 'day'));
        $paid = 0;
        $monthly = null;
        foreach ($points as $day => $point) {
            $paid += $onDay[$day] ?? 0;
            if ($paid > 0) {
                $room = max(0, intdiv($point['expected_minor'], $paid));
                $monthly = $monthly === null ? $room : min($monthly, $room);
            }
        }
        $total = $monthly === null ? null : $monthly * $count;

        return $available === null ? $total : max(0, min($total ?? $available, $available));
    }

    /**
     * Grafik: bu aydan en az 12 ay, yeni alışverişin son taksitine kadar.
     *
     * @param  array<string, int>  $current
     * @param  array<string, int>  $added
     * @return list<array{month: string, current: int, added: int}>
     */
    private function months(array $current, array $added, CarbonImmutable $today): array
    {
        $end = max((string) array_key_last($added), $today->startOfMonth()->addMonths(CardOverview::SCHEDULE_MONTHS - 1)->format('Y-m'));
        $months = [];
        for ($m = $today->startOfMonth(); ($key = $m->format('Y-m')) <= $end; $m = $m->addMonth()) {
            $months[] = ['month' => $key, 'current' => $current[$key] ?? 0, 'added' => $added[$key] ?? 0];
        }

        return $months;
    }
}
