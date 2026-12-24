<?php

namespace App\Services\Cards;

use App\Domain\Card\StatementBalance;
use App\Domain\Card\StatementCycle;
use App\Domain\Card\StatementSettlement;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Services\AccountService;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

/**
 * Kredi kartlarının özeti: borç, kullanılabilir limit, ekstreler ve gelecek
 * ayların taksit yükü. Hiçbir şey saklanmaz; her istekte hareketlerden
 * hesaplanır (ADR 0002, 0018).
 *
 * Ekstre tutarı yalnızca o dönemin hareketleridir (harcama − iade). Önceki
 * dönemden ödenmeden kalan borç ekstreye eklenmez, ayrı gösterilir
 * (carried_over_minor). Ödeme ve iadeler en eski borçtan başlayarak düşer
 * (StatementSettlement, ADR 0069).
 *
 * Sorgu düzeni: kart sayısı ne olursa olsun dönem toplamları sabit sayıda
 * "kart × gün" sorgusuyla okunur (CardLedger); son ekstre, açık dönem ve
 * son ödeme tahminleri bu günlük tablolardan bellekte toplanır. Planlar da tek sorguda yüklenir.
 */
class CardOverview
{
    /** Taksit yükü bu kadar ay ileriye gösterilir. */
    public const SCHEDULE_MONTHS = 12;

    public function __construct(private AccountService $accounts) {}

    /**
     * @return array{cards: list<array<string, mixed>>, schedule: list<array{month: string, currency: string, amount_minor: int}>}
     */
    public function forUser(int $userId, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        // Bakiye yalnızca kartlar için hesaplanır.
        $cards = Account::activeOf($userId)->where('type', Account::CREDIT_CARD)->values();
        $cards->loadMissing('cardCycles');
        $this->accounts->attachBalances($cards);
        $until = $today->startOfMonth()->addMonths(self::SCHEDULE_MONTHS)->subDay();

        $from = $today;
        foreach ($cards as $card) {
            $cycle = $card->statementCycle();
            if ($cycle !== null) {
                $from = $from->min($cycle->periodStart(self::firstOpenClosing($cycle, $today)));
            }
        }
        $ledger = CardLedger::forUser($userId, $from, $today);

        $plans = InstallmentPlan::activeOf($userId)->whereIn('account_id', $cards->modelKeys())->groupBy('account_id');

        $result = [];
        $totals = [];
        foreach ($cards as $card) {
            $currency = $card->opening_balance->currency;
            $cardPlans = $plans->get($card->id, collect());

            $pending = Money::zero($currency);
            $months = [];
            foreach ($cardPlans as $plan) {
                $pending = $pending->plus($plan->remaining());
                foreach ($plan->pendingInstallments($until) as $item) {
                    $month = $item['date']->format('Y-m');
                    $months[$month] = ($months[$month] ?? 0) + $item['amount']->minor;
                }
            }
            ksort($months);
            foreach ($months as $month => $minor) {
                $key = $month.'|'.$currency->value;
                $totals[$key] = ($totals[$key] ?? 0) + $minor;
            }

            $balance = $card->balance ?? $card->opening_balance;
            $debt = $balance->isNegative() ? $balance->negate() : Money::zero($currency);
            $limit = $card->credit_limit;

            $cycle = $card->statementCycle();
            $settlement = $cycle ? $this->settlement($ledger, $card, $cycle, self::firstOpenClosing($cycle, $today), $today) : null;
            // Son ekstreden öncekiler; vadesi gelmemiş olanlar en erken vadeyle birlikte ödenir.
            $previous = array_slice($settlement->statements ?? [], 0, -1);
            $waiting = array_values(array_filter($previous, fn (StatementBalance $s) => $s->dueOn >= $today && $s->remaining > 0));
            $unpaid = array_sum(array_column($previous, 'remaining'));
            $upcoming = array_sum(array_column($waiting, 'remaining'));
            $lapsed = $unpaid - $upcoming;
            $older = $settlement->openingRemaining ?? 0;
            $result[] = [
                'account_id' => $card->id,
                'name' => $card->name,
                'currency' => $currency->value,
                'debt_minor' => $debt->minor,
                // Fazla ödenmiş kart: borç yok, bakiye artıda.
                'credit_minor' => max(0, $balance->minor),
                'pending_installments_minor' => $pending->minor,
                'limit_minor' => $limit?->minor,
                // Taksitler bankada limiti alışveriş anında bloke eder.
                'available_minor' => $limit?->minus($debt)->minus($pending)->minor,
                'statement_day' => $card->statement_day,
                'payment_due_days' => $cycle ? $card->payment_due_days ?? Account::DEFAULT_PAYMENT_DUE_DAYS : null,
                // Yalnızca hesap içindir; API'ye yazılmaz.
                'cycle' => $cycle,
                // Son ekstreden önceki dönemlerden ödenmeden kalan. Vadesi geçen kısmı bugünün
                // borcudur; önceki ekstrenin vadesi gelmemiş kalanı kendi son ödeme gününde.
                'carried_over_minor' => $older + $unpaid,
                'overdue_minor' => $older + $lapsed,
                'previous_due' => $waiting === [] ? null : ['days_left' => (int) $today->diffInDays(min(array_column($waiting, 'dueOn')), false), 'remaining_minor' => $upcoming],
                // Açılış borcunun vadesi bilinmez: ödenecek sayılır ama "gecikti" denmez.
                'past_due' => $lapsed > 0 || $older > max(0, -$card->opening_balance->minor),
                'last_statement' => $settlement ? $this->lastStatement($ledger, $card, $cycle, $settlement, $today) : null,
                'current_period' => $cycle ? $this->currentPeriod($ledger, $card, $cycle, $today, $cardPlans) : null,
                'active_plans' => $cardPlans->count(),
                'schedule' => array_map(
                    fn (string $month, int $minor) => ['month' => $month, 'amount_minor' => $minor],
                    array_keys($months),
                    array_values($months),
                ),
            ];
        }

        ksort($totals);
        $schedule = [];
        foreach ($totals as $key => $minor) {
            [$month, $currency] = explode('|', $key);
            $schedule[] = ['month' => $month, 'currency' => $currency, 'amount_minor' => $minor];
        }

        return ['cards' => $result, 'schedule' => $schedule];
    }

    /**
     * Ayrı izlenecek ilk ekstre: en az son iki ekstre, vadesi hâlâ gelmemiş daha
     * eskisi varsa ondan başlanır. Ondan öncekilerin vadesi geçmiştir.
     */
    private static function firstOpenClosing(StatementCycle $cycle, CarbonImmutable $today): CarbonImmutable
    {
        $first = $cycle->lastClosing($cycle->lastClosing($today));
        while ($cycle->dueFor($previous = $cycle->lastClosing($first)) >= $today) {
            $first = $previous;
        }

        return $first;
    }

    /**
     * $first kesiminden son kesime kadarki ekstreler ve açık dönem. Dönem
     * başındaki borç bugünkü bakiyeden geriye bulunur; geçmişin tamamı okunmaz.
     */
    private function settlement(CardLedger $ledger, Account $card, StatementCycle $cycle, CarbonImmutable $first, CarbonImmutable $today): StatementSettlement
    {
        $start = $cycle->periodStart($first);
        $statements = [];
        for ($closing = $first, $last = $cycle->lastClosing($today); $closing->lessThanOrEqualTo($last); $closing = $cycle->nextClosing($closing)) {
            $statements[] = ['closing' => $closing, 'due' => $cycle->dueFor($closing), 'charged' => $ledger->charged($card->id, $cycle->periodStart($closing), $closing)];
        }
        $credits = $ledger->credited($card->id, $start, $today);
        $opening = $credits - $ledger->charged($card->id, $start, $today) - ($card->balance ?? $card->opening_balance)->minor;

        // Dönem başında kart artıdaysa o tutar da alacaktır.
        return StatementSettlement::settle(max(0, $opening), $statements, $ledger->charged($card->id, $last->addDay(), $today), $credits + max(0, -$opening));
    }

    /**
     * Kesilmiş son ekstre: tutar, son ödeme günü, bu ekstreye sayılan ödemeler
     * ve kalan.
     *
     * @return array{closing_on: string, due_on: string, days_left: int, amount_minor: int, paid_minor: int, remaining_minor: int}
     */
    private function lastStatement(CardLedger $ledger, Account $card, StatementCycle $cycle, StatementSettlement $settlement, CarbonImmutable $today): array
    {
        $closing = $cycle->lastClosing($today);
        $due = $cycle->dueFor($closing);
        $remaining = $settlement->remainingFor($closing);
        // Dönemin iadesi daha eski borcu kapattıysa bu ekstrenin tutarından ayrıca düşülmez.
        $spent = $ledger->spent($card->id, $cycle->periodStart($closing), $closing);
        $amount = $remaining > 0 ? max($remaining, $spent) : $spent;

        return [
            'closing_on' => $closing->toDateString(),
            'due_on' => $due->toDateString(),
            'days_left' => (int) $today->diffInDays($due, false),
            'amount_minor' => $amount,
            'paid_minor' => max(0, $amount - $remaining),
            'remaining_minor' => $remaining,
        ];
    }

    /**
     * Açık dönem: bugüne kadarki harcama ve dönem sonuna kadar düşecek
     * taksitlerle tahmini ekstre.
     *
     * @param  iterable<InstallmentPlan>  $plans
     * @return array{start_on: string, closing_on: string, due_on: string, spent_minor: int, upcoming_installments_minor: int}
     */
    private function currentPeriod(CardLedger $ledger, Account $card, StatementCycle $cycle, CarbonImmutable $today, iterable $plans): array
    {
        $closing = $cycle->closingFor($today);
        $start = $cycle->periodStart($closing);
        $upcoming = 0;
        foreach ($plans as $plan) {
            foreach ($plan->pendingInstallments($closing) as $item) {
                if ($item['date']->greaterThan($today)) {
                    $upcoming += $item['amount']->minor;
                }
            }
        }

        return [
            'start_on' => $start->toDateString(),
            'closing_on' => $closing->toDateString(),
            'due_on' => $cycle->dueFor($closing)->toDateString(),
            'spent_minor' => $ledger->spent($card->id, $start, $today),
            'upcoming_installments_minor' => $upcoming,
        ];
    }

    /**
     * Son ödeme günü $from–$to arasına düşen ekstreler. Kesilmiş ekstrede
     * tutar dönemin net harcamasıdır; açık dönemde bugüne kadarki harcama
     * artı kesime kadar düşecek taksitlerdir (tahmin). remaining_minor, ödeme
     * ve iadeler en eski borçtan düşüldükten sonra bu ekstreden ödenecek olandır.
     *
     * @return list<array{date: string, account_id: int, name: string, currency: string, amount_minor: int, closing_on: string, estimated: bool, remaining_minor: int}>
     */
    public function dueDates(int $userId, CarbonImmutable $from, CarbonImmutable $to, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        $cards = Account::where('user_id', $userId)->active()
            ->where('type', Account::CREDIT_CARD)
            ->whereNotNull('statement_day')
            ->with('cardCycles')
            ->orderBy('id')
            ->get();
        if ($cards->isEmpty()) {
            return [];
        }

        // Önce aralığa düşen kesimler bulunur; hareketler birlikte yüklenir.
        $periods = [];
        $first = [];
        $windowStart = $today;
        foreach ($cards as $card) {
            $cycle = $card->statementCycle();
            if ($cycle === null) {
                continue;
            }
            foreach ($cycle->closingsDueBetween($from, $to) as $closing) {
                $periods[] = [$card, $cycle, $closing];
                $first[$card->id] ??= $closing->min($cycle->lastClosing($today));
                $windowStart = $windowStart->min($cycle->periodStart($first[$card->id]));
            }
        }
        if ($periods === []) {
            return [];
        }

        $this->accounts->attachBalances($cards);
        $ledger = CardLedger::load($cards->modelKeys(), $windowStart, $today);
        $settlements = [];
        foreach ($cards as $card) {
            if (isset($first[$card->id]) && ($cycle = $card->statementCycle()) !== null) {
                $settlements[$card->id] = $this->settlement($ledger, $card, $cycle, $first[$card->id], $today);
            }
        }
        // Taksitler yalnızca açık dönemin tahmininde gerekir.
        $plans = collect($periods)->contains(fn ($p) => $p[2]->greaterThanOrEqualTo($today))
            ? InstallmentPlan::whereIn('account_id', $cards->modelKeys())
                ->where('status', InstallmentPlan::ACTIVE)
                ->get()
                ->groupBy('account_id')
            : collect();

        $events = [];
        foreach ($periods as [$card, $cycle, $closing]) {
            $start = $cycle->periodStart($closing);
            $estimated = $closing->greaterThanOrEqualTo($today);
            $amount = $ledger->spent($card->id, $start, $estimated ? $today : $closing);
            $settlement = $settlements[$card->id];
            // Dağıtımda açık dönem vardır; sonraki dönemlerde yalnızca gelecek taksitler olur.
            $remaining = match (true) {
                ! $estimated => $settlement->remainingFor($closing),
                $start->lessThanOrEqualTo($today) => $settlement->openRemaining - $settlement->creditSurplus,
                default => 0,
            };
            if ($estimated) {
                // Açık dönem: bugünden sonra kesime kadar düşecek taksitler eklenir.
                foreach ($plans->get($card->id, []) as $plan) {
                    foreach ($plan->pendingInstallments($closing) as $item) {
                        if ($item['date']->greaterThanOrEqualTo($start)) {
                            $amount += $item['amount']->minor;
                            $remaining += $item['amount']->minor;
                        }
                    }
                }
            }
            $events[] = [
                'date' => $cycle->dueFor($closing)->toDateString(),
                'account_id' => $card->id,
                'name' => $card->name,
                'currency' => $card->currency,
                'amount_minor' => max(0, $amount),
                'closing_on' => $closing->toDateString(),
                'estimated' => $estimated,
                'remaining_minor' => max(0, $remaining),
            ];
        }

        return $events;
    }
}
