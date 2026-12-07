<?php

namespace App\Services\Cards;

use App\Domain\Card\StatementCycle;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Services\AccountService;
use Carbon\CarbonImmutable;

/**
 * Kredi kartlarının özeti: borç, kullanılabilir limit, ekstreler ve gelecek
 * ayların taksit yükü. Hiçbir şey saklanmaz; her istekte hareketlerden
 * hesaplanır (ADR 0002, 0018).
 *
 * Ekstre tutarı yalnızca o dönemin hareketleridir (harcama − iade). Önceki
 * dönemden ödenmeden kalan borç ekstreye eklenmez; kartın toplam borcunda
 * (bakiye) görünür.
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
        $today = ($today ?? CarbonImmutable::today())->startOfDay();
        $cards = $this->accounts->listFor($userId)->filter(fn (Account $a) => $a->isCreditCard())->values();
        $until = $today->startOfMonth()->addMonths(self::SCHEDULE_MONTHS)->subDay();

        $plans = InstallmentPlan::with('category')
            ->where('user_id', $userId)
            ->whereIn('account_id', $cards->modelKeys())
            ->where('status', InstallmentPlan::ACTIVE)
            ->get()
            ->groupBy('account_id');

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
            $result[] = [
                'account_id' => $card->id,
                'name' => $card->name,
                'currency' => $currency->value,
                'debt_minor' => $debt->minor,
                'pending_installments_minor' => $pending->minor,
                'limit_minor' => $limit?->minor,
                // Taksitler bankada limiti alışveriş anında bloke eder.
                'available_minor' => $limit?->minus($debt)->minus($pending)->minor,
                'statement_day' => $card->statement_day,
                'payment_due_days' => $cycle?->paymentDueDays,
                'last_statement' => $cycle ? $this->lastStatement($card, $cycle, $today) : null,
                'current_period' => $cycle ? $this->currentPeriod($card, $cycle, $today, $cardPlans) : null,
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
     * Kesilmiş son ekstre: tutar, son ödeme günü, kesimden bu yana yapılan
     * ödemeler (karta gelen transferler) ve kalan.
     *
     * @return array{closing_on: string, due_on: string, days_left: int, amount_minor: int, paid_minor: int, remaining_minor: int}
     */
    private function lastStatement(Account $card, StatementCycle $cycle, CarbonImmutable $today): array
    {
        $closing = $cycle->lastClosing($today);
        $due = $cycle->dueFor($closing);
        $amount = $this->netSpending($card->id, $cycle->periodStart($closing), $closing);
        $paid = (int) Transfer::where('to_account_id', $card->id)
            ->where('date', '>', $closing->toDateString())
            ->where('date', '<=', $today->toDateString())
            ->sum('amount_minor');

        return [
            'closing_on' => $closing->toDateString(),
            'due_on' => $due->toDateString(),
            'days_left' => (int) $today->diffInDays($due, false),
            'amount_minor' => $amount,
            'paid_minor' => $paid,
            'remaining_minor' => max(0, $amount - $paid),
        ];
    }

    /**
     * Açık dönem: bugüne kadarki harcama ve dönem sonuna kadar düşecek
     * taksitlerle tahmini ekstre.
     *
     * @param  iterable<InstallmentPlan>  $plans
     * @return array{start_on: string, closing_on: string, due_on: string, spent_minor: int, upcoming_installments_minor: int}
     */
    private function currentPeriod(Account $card, StatementCycle $cycle, CarbonImmutable $today, iterable $plans): array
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
            'spent_minor' => $this->netSpending($card->id, $start, $today),
            'upcoming_installments_minor' => $upcoming,
        ];
    }

    /**
     * Son ödeme günü $from–$to arasına düşen ekstreler. Kesilmiş ekstrede
     * tutar dönemin net harcamasıdır; açık dönemde bugüne kadarki harcama
     * artı kesime kadar düşecek taksitlerdir (tahmin).
     *
     * @return list<array{date: string, account_id: int, name: string, currency: string, amount_minor: int, closing_on: string, estimated: bool}>
     */
    public function dueDates(int $userId, CarbonImmutable $from, CarbonImmutable $to, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::today())->startOfDay();
        $cards = Account::where('user_id', $userId)->active()
            ->where('type', Account::CREDIT_CARD)
            ->whereNotNull('statement_day')
            ->get();

        $events = [];
        foreach ($cards as $card) {
            $cycle = $card->statementCycle();
            if ($cycle === null) {
                continue;
            }
            // Son ödemesi aralığa düşebilecek ilk kesimden başlayıp ilerle.
            for ($closing = $cycle->closingFor($from->subDays($cycle->paymentDueDays)); $cycle->dueFor($closing)->lessThanOrEqualTo($to); $closing = $closing->addMonth()) {
                $due = $cycle->dueFor($closing);
                if ($due->lessThan($from)) {
                    continue;
                }
                $estimated = $closing->greaterThanOrEqualTo($today);
                $amount = $this->netSpending($card->id, $cycle->periodStart($closing), $estimated ? $today : $closing);
                if ($estimated) {
                    foreach (InstallmentPlan::where('account_id', $card->id)->where('status', InstallmentPlan::ACTIVE)->get() as $plan) {
                        foreach ($plan->pendingInstallments($closing) as $item) {
                            if ($item['date']->greaterThanOrEqualTo($cycle->periodStart($closing))) {
                                $amount += $item['amount']->minor;
                            }
                        }
                    }
                }
                $events[] = [
                    'date' => $due->toDateString(),
                    'account_id' => $card->id,
                    'name' => $card->name,
                    'currency' => $card->currency,
                    'amount_minor' => max(0, $amount),
                    'closing_on' => $closing->toDateString(),
                    'estimated' => $estimated,
                ];
            }
        }

        return $events;
    }

    /** Dönemdeki harcamalar eksi iadeler (gelir olarak girilen tutarlar). */
    private function netSpending(int $accountId, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) Transaction::where('account_id', $accountId)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount_minor ELSE -amount_minor END), 0) as net")
            ->value('net');
    }
}
