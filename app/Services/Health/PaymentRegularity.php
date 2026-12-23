<?php

namespace App\Services\Health;

use App\Models\Account;
use App\Models\PersonalDebt;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Services\AccountService;
use App\Services\Cards\CardLedger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Zamanında yapılan ödemeler. Yalnızca kullanıcının kendi yazdığı ödemeler
 * kanıttır: tutarı değişen faturaların ödenmesi, karta yapılan ödemeler ve
 * kişilere borçların kapanması. Zamanlayıcının kendiliğinden yazdığı düzenli
 * işlem ve kredi taksidi ödemenin yapıldığını göstermez, sayılmaz.
 */
final class PaymentRegularity
{
    public function __construct(private AccountService $accounts) {}

    /** @return array{on_time: int, total: int} Son $days günde günü (ve $grace gün payı) dolmuş ödemeler. */
    public function count(int $userId, string $currency, CarbonImmutable $today, int $days, int $grace): array
    {
        $from = $today->subDays($days);
        $until = $today->subDays($grace);
        $onTime = $total = 0;
        $add = function (bool $ok) use (&$onTime, &$total) {
            $total++;
            $onTime += $ok ? 1 : 0;
        };
        $late = fn (string $due) => CarbonImmutable::parse($due)->addDays($grace)->toDateString();

        // Değişken faturalar: kullanıcı ödeyince yazılır; bekleyen ve günü geçmiş olan gecikmiştir.
        // Önce kurallar: işlemler (kural, tekrar günü) dizininden bulunur, geçmişin tamamı taranmaz.
        $rules = RecurringRule::allOf($userId)->where('amount_varies', true)->modelKeys();
        $paid = $rules === [] ? [] : DB::table('transactions')->whereIn('recurring_rule_id', $rules)
            ->where('user_id', $userId)->where('type', 'expense')->where('currency', $currency)
            ->whereBetween('recurring_occurrence_on', [$from->toDateString(), $until->toDateString()])
            ->get(['date', 'recurring_occurrence_on']);
        foreach ($paid as $row) {
            $add(substr((string) $row->date, 0, 10) <= $late((string) $row->recurring_occurrence_on));
        }
        // Arşivli hesabın bekleyeni hiçbir yerde görünmez ve ödenemez; gecikme sayılmaz.
        foreach (RecurringPending::openOf($userId) as $p) {
            $due = $p->due_on->toDateString();
            if ($p->rule?->currency === $currency && $p->rule->type === 'expense' && $due >= $from->toDateString() && $due <= $until->toDateString()) {
                $add(false);
            }
        }

        $debts = PersonalDebt::datedOf($userId, PersonalDebt::BORROWED)->where('currency', $currency)
            ->filter(fn (PersonalDebt $d) => $d->dueDay() >= $from->toDateString() && $d->dueDay() <= $until->toDateString());
        foreach ($debts as $debt) {
            $add($debt->remaining() <= 0 && (string) $debt->payments->max('paid_on')?->toDateString() <= $late($debt->dueDay()));
        }

        foreach ($this->statements($userId, $currency, $from, $until, $today) as [$card, $ledger, $closing, $due]) {
            // Kesim günündeki borç: bugünkü borçtan sonraki hareketler geri alınır. Borç kalmadıysa ekstre erken ödenmiştir.
            $after = $closing->addDay();
            $debt = -(int) $card->balance?->minor - $ledger->spent($card->id, $after, $today) + $ledger->paid($card->id, $after, $today);
            // Asgari ödeme uygulamada bilinmez: son güne kadar bir ödeme yapılmış olması yeterlidir.
            $add($debt <= 0 || $ledger->paid($card->id, $after, $due->addDays($grace)) > 0);
        }

        return ['on_time' => $onTime, 'total' => $total];
    }

    /** @return list<array{0: Account, 1: CardLedger, 2: CarbonImmutable, 3: CarbonImmutable}> Harcaması olan, son ödeme günü aralıkta ekstreler. */
    private function statements(int $userId, string $currency, CarbonImmutable $from, CarbonImmutable $until, CarbonImmutable $today): array
    {
        $periods = [];
        $start = $today;
        $cards = Account::activeOf($userId)->where('type', Account::CREDIT_CARD)->where('currency', $currency)->whereNotNull('statement_day')->values();
        foreach ($cards as $card) {
            $cycle = $card->statementCycle();
            if ($cycle === null) {
                continue;
            }
            for ($closing = $cycle->closingFor($from->subDays($cycle->paymentDueDays)); $cycle->dueFor($closing) <= $until; $closing = $closing->addMonth()) {
                if ($cycle->dueFor($closing) >= $from) {
                    $periods[] = [$card, $cycle->periodStart($closing), $closing, $cycle->dueFor($closing)];
                    $start = $start->min($cycle->periodStart($closing));
                }
            }
        }
        if ($periods === []) {
            return [];
        }
        $this->accounts->attachBalances($cards);
        $ledger = CardLedger::forUser($userId, $start, $today);

        return array_values(array_map(fn (array $p) => [$p[0], $ledger, $p[2], $p[3]], array_filter($periods, fn (array $p) => $ledger->spent($p[0]->id, $p[1], $p[2]) > 0)));
    }
}
