<?php

namespace App\Services\Cards;

use App\Domain\Card\StatementCycle;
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
 * dönemden ödenmeden kalan borç ekstreye eklenmez; kartın toplam borcunda
 * (bakiye) görünür.
 *
 * Sorgu düzeni: kart sayısı ne olursa olsun dönem toplamları için tek
 * "kart × gün → net harcama" ve tek "kart × gün → gelen ödeme" sorgusu
 * atılır (CardLedger); son ekstre, açık dönem ve son ödeme tahminleri bu
 * günlük tablolardan bellekte toplanır. Planlar da tek sorguda yüklenir.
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
        $cards = Account::where('user_id', $userId)->active()->where('type', Account::CREDIT_CARD)->orderBy('id')->get();
        $this->accounts->attachBalances($cards);
        $until = $today->startOfMonth()->addMonths(self::SCHEDULE_MONTHS)->subDay();

        // Bütün kartların son ekstre başından bugüne günlük hareketleri: iki sorgu.
        $from = $today;
        foreach ($cards as $card) {
            $cycle = $card->statementCycle();
            if ($cycle !== null) {
                $from = $from->min($cycle->periodStart($cycle->lastClosing($today)));
            }
        }
        $ledger = CardLedger::load($cards->modelKeys(), $from, $today);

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
                'last_statement' => $cycle ? $this->lastStatement($ledger, $card, $cycle, $today) : null,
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
     * Kesilmiş son ekstre: tutar, son ödeme günü, kesimden bu yana yapılan
     * ödemeler (karta gelen transferler) ve kalan.
     *
     * @return array{closing_on: string, due_on: string, days_left: int, amount_minor: int, paid_minor: int, remaining_minor: int}
     */
    private function lastStatement(CardLedger $ledger, Account $card, StatementCycle $cycle, CarbonImmutable $today): array
    {
        $closing = $cycle->lastClosing($today);
        $due = $cycle->dueFor($closing);
        $amount = $ledger->spent($card->id, $cycle->periodStart($closing), $closing);
        $paid = $ledger->paid($card->id, $closing->addDay(), $today);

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
     * artı kesime kadar düşecek taksitlerdir (tahmin).
     *
     * @return list<array{date: string, account_id: int, name: string, currency: string, amount_minor: int, closing_on: string, estimated: bool, paid_after_closing: int}>
     */
    public function dueDates(int $userId, CarbonImmutable $from, CarbonImmutable $to, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        $cards = Account::where('user_id', $userId)->active()
            ->where('type', Account::CREDIT_CARD)
            ->whereNotNull('statement_day')
            ->orderBy('id')
            ->get();
        if ($cards->isEmpty()) {
            return [];
        }

        // Önce aralığa düşen kesimler bulunur; hareketler tek sorguda yüklenir.
        $periods = [];
        $windowStart = $today;
        foreach ($cards as $card) {
            $cycle = $card->statementCycle();
            if ($cycle === null) {
                continue;
            }
            // Son ödemesi aralığa düşebilecek ilk kesimden başlayıp ilerle.
            for ($closing = $cycle->closingFor($from->subDays($cycle->paymentDueDays)); $cycle->dueFor($closing)->lessThanOrEqualTo($to); $closing = $closing->addMonth()) {
                if ($cycle->dueFor($closing)->lessThan($from)) {
                    continue;
                }
                $periods[] = [$card, $cycle, $closing];
                $windowStart = $windowStart->min($cycle->periodStart($closing));
            }
        }
        if ($periods === []) {
            return [];
        }

        $ledger = CardLedger::load($cards->modelKeys(), $windowStart, $today);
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
            if ($estimated) {
                // Açık dönem: bugünden sonra kesime kadar düşecek taksitler eklenir.
                foreach ($plans->get($card->id, []) as $plan) {
                    foreach ($plan->pendingInstallments($closing) as $item) {
                        if ($item['date']->greaterThanOrEqualTo($start)) {
                            $amount += $item['amount']->minor;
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
                // Kesimden bugüne karta yapılan ödemeler (açık dönemde 0).
                'paid_after_closing' => $estimated ? 0 : $ledger->paid($card->id, $closing->addDay(), $today),
            ];
        }

        return $events;
    }
}
