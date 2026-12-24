<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\SpendingPlanSetting;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Cards\CardOverview;
use App\Services\Cards\CashLine;
use App\Services\Planning\PaymentReminders;
use App\Services\Planning\SpendingPlan;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/** Kart ödemelerinin en eski borçtan düşülmesi (ADR 0069): özet, hatırlatma, harcama planı. */
class CardSettlementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Account $card;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-03-20 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '32500']);
        $this->card = $this->card();
        $this->category = Category::factory()->create(['user_id' => $this->user->id]);
    }

    /** @param  array<string, mixed>  $data */
    private function card(array $data = []): Account
    {
        return Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Kart', 'type' => 'credit_card', 'opening_balance' => '0',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000', ...$data]);
    }

    private function spend(int $minor, string $date, string $type = 'expense', ?Account $card = null): void
    {
        Transaction::forceCreate(['user_id' => $this->user->id, 'account_id' => ($card ?? $this->card)->id, 'category_id' => $this->category->id,
            'type' => $type, 'amount_minor' => $minor, 'currency' => 'TRY', 'date' => $date]);
    }

    private function pay(int $minor, string $date, ?Account $card = null, bool $out = false): void
    {
        $ends = [$this->bank->id, ($card ?? $this->card)->id];
        [$from, $to] = $out ? array_reverse($ends) : $ends;
        Transfer::forceCreate(['user_id' => $this->user->id, 'from_account_id' => $from, 'to_account_id' => $to, 'amount_minor' => $minor, 'currency' => 'TRY', 'date' => $date]);
    }

    /** @return array<string, mixed> */
    private function overview(): array
    {
        return app(CardOverview::class)->forUser($this->user->id)['cards'][0];
    }

    /** @return list<array{string, int, bool}> */
    private function cashPayments(): array
    {
        $line = app(CashLine::class)->build($this->user->id, 'TRY', 90, BusinessDate::today());

        return array_map(fn (array $p) => [$p['date'], $p['amount_minor'], $p['estimated']], $line['payments']);
    }

    /** @return array<string, mixed> */
    private function plan(string $payday = '2026-04-10'): array
    {
        SpendingPlanSetting::updateOrCreate(['user_id' => $this->user->id, 'currency' => 'TRY'], ['source' => 'date', 'payday' => $payday]);

        return app(SpendingPlan::class)->for($this->user->id, 'TRY', BusinessDate::today());
    }

    public function test_debt_paid_before_the_closing_day_is_settled_everywhere(): void
    {
        $this->spend(100000, '2026-03-01');
        $this->pay(100000, '2026-03-10');

        $card = $this->overview();
        $this->assertSame([0, 0], [$card['debt_minor'], $card['carried_over_minor']]);
        $this->assertSame([100000, 100000, 0], [$card['last_statement']['amount_minor'], $card['last_statement']['paid_minor'], $card['last_statement']['remaining_minor']]);
        $this->assertSame([], app(PaymentReminders::class)->upcoming($this->user->id, 7, BusinessDate::today()));
        $this->assertSame([], $this->cashPayments());
        $this->assertSame(0, $this->plan()['payments']['cards']);
    }

    public function test_partial_early_payment_and_later_payment_leave_the_same_remainder_everywhere(): void
    {
        $this->spend(100000, '2026-03-01');
        $this->pay(30000, '2026-03-10');
        $this->pay(20000, '2026-03-18');
        $this->spend(7000, '2026-03-19');

        $card = $this->overview();
        $this->assertSame([57000, 50000, 50000], [$card['debt_minor'], $card['last_statement']['paid_minor'], $card['last_statement']['remaining_minor']]);
        $this->assertSame([50000], array_column(app(PaymentReminders::class)->upcoming($this->user->id, 7, BusinessDate::today()), 'amount_minor'));
        $this->assertSame([['2026-03-25', 50000, false], ['2026-04-25', 7000, true]], $this->cashPayments());
    }

    public function test_an_overdue_statement_is_due_today_and_not_a_month_later(): void
    {
        // Şubat ekstresinin son günü 25 Şubat'tı; Mart ekstresininki 25 Mart, açık döneminki 25 Nisan.
        $this->spend(100000, '2026-02-10');
        $this->spend(40000, '2026-03-05');
        $this->spend(5000, '2026-03-18');

        $this->assertSame([['2026-03-20', 100000, false], ['2026-03-25', 40000, false], ['2026-04-25', 5000, true]], $this->cashPayments());

        $plan = $this->plan();
        $this->assertSame([140000, 3250000 - 140000], [$plan['payments']['cards'], $plan['free_minor']]);
        $this->assertSame(['2026-03-20', '2026-03-25'], array_column($plan['items'], 'date'));

        $card = $this->overview();
        $this->assertSame([100000, 40000, true], [$card['carried_over_minor'], $card['last_statement']['remaining_minor'], $card['past_due']]);
        $this->actingAs($this->user)->get('/cards')->assertOk()->assertSee('Ödeme gecikti')->assertSee('Bunun ₺1.000,00 kadarı son ekstreden önceki dönemlerden kaldı.');
    }

    public function test_one_payment_closes_old_statements_first(): void
    {
        $this->spend(100000, '2026-02-10');
        $this->spend(40000, '2026-03-05');
        $this->spend(5000, '2026-03-18');
        $this->pay(120000, '2026-03-19');

        $this->assertSame([['2026-03-25', 20000, false], ['2026-04-25', 5000, true]], $this->cashPayments());
        $this->assertFalse($this->overview()['past_due']);
    }

    public function test_a_previous_statement_whose_due_day_has_not_come_keeps_its_day(): void
    {
        // 15 Şubat kesimi + 31 gün = 18 Mart; 16 Mart'ta son kesim 15 Mart'tır ama Şubat'ın süresi dolmamıştır.
        $this->travelTo('2026-03-16 10:00:00');
        $this->card->update(['payment_due_days' => 31]);
        $this->spend(100000, '2026-02-10');
        $this->spend(40000, '2026-03-05');

        $this->assertSame([['2026-03-18', 100000, false], ['2026-04-15', 40000, false]], $this->cashPayments());
        $this->assertSame([100000, false], [$this->overview()['carried_over_minor'], $this->overview()['past_due']]);

        // Son gün gecikme değildir, ertesi gün gecikmedir.
        $this->travelTo('2026-03-18 10:00:00');
        $this->assertFalse($this->overview()['past_due']);
        $this->travelTo('2026-03-19 10:00:00');
        $this->assertTrue($this->overview()['past_due']);
        $this->assertSame(['2026-03-19', 100000, false], $this->cashPayments()[0]);
    }

    public function test_opening_debt_is_paid_first_and_due_today_without_being_called_late(): void
    {
        $this->card->update(['opening_balance' => '-800']);
        $this->spend(100000, '2026-03-05');
        $this->assertSame([['2026-03-20', 80000, false], ['2026-03-25', 100000, false]], $this->cashPayments());
        $this->assertFalse($this->overview()['past_due']);

        $this->pay(90000, '2026-03-18');
        $this->assertSame([['2026-03-25', 90000, false]], $this->cashPayments());

        // Açılış borcunu aşan eski borç yalnızca ödenmemiş harcamadan gelebilir.
        $this->spend(100000, '2025-11-05');
        $this->assertSame([90000, true], [$this->overview()['carried_over_minor'], $this->overview()['past_due']]);
    }

    public function test_overpayment_reduces_the_open_period_and_the_rest_is_credit(): void
    {
        $this->spend(100000, '2026-03-05');
        $this->spend(30000, '2026-03-18');
        $this->pay(110000, '2026-03-19');
        $this->assertSame([['2026-04-25', 20000, true]], $this->cashPayments());

        $this->pay(50000, '2026-03-19');
        $card = $this->overview();
        $this->assertSame([0, 30000, 0], [$card['debt_minor'], $card['credit_minor'], $card['last_statement']['remaining_minor']]);
        $this->assertSame([], $this->cashPayments());
    }

    public function test_a_refund_is_counted_once_and_a_card_withdrawal_is_debt_of_its_own_period(): void
    {
        $this->spend(100000, '2026-03-05');
        $this->spend(30000, '2026-03-18', 'income');
        $this->pay(20000, '2026-03-19', out: true);

        $card = $this->overview();
        $this->assertSame([90000, 70000, 0], [$card['debt_minor'], $card['last_statement']['remaining_minor'], $card['carried_over_minor']]);
        $this->assertSame([['2026-03-25', 70000, false], ['2026-04-25', 20000, true]], $this->cashPayments());
    }

    public function test_a_refund_that_closed_older_debt_does_not_also_shrink_its_own_statement(): void
    {
        $this->spend(50000, '2026-02-10');
        $this->spend(100000, '2026-03-05');
        $this->spend(30000, '2026-03-06', 'income');

        $card = $this->overview();
        $this->assertSame([120000, 20000], [$card['debt_minor'], $card['carried_over_minor']]);
        $this->assertSame([100000, 0, 100000], [$card['last_statement']['amount_minor'], $card['last_statement']['paid_minor'], $card['last_statement']['remaining_minor']]);
    }

    public function test_a_period_with_only_a_refund_keeps_its_negative_amount(): void
    {
        $this->spend(30000, '2026-03-06', 'income');

        $s = $this->overview()['last_statement'];
        $this->assertSame([-30000, 0, 0], [$s['amount_minor'], $s['paid_minor'], $s['remaining_minor']]);
    }

    public function test_early_payment_lowers_the_estimate_of_the_open_statement_in_reminders(): void
    {
        // 22 Mart kesimi, 24 Mart son ödeme: dönem açık.
        $this->card->update(['statement_day' => 22, 'payment_due_days' => 2]);
        $this->spend(25000, '2026-03-18');
        $this->pay(10000, '2026-03-19');
        $reminders = fn () => array_map(fn (array $i) => [$i['due_on'], $i['amount_minor'], $i['estimated']], app(PaymentReminders::class)->upcoming($this->user->id, 7, BusinessDate::today()));
        $this->assertSame([['2026-03-24', 15000, true]], $reminders());

        $this->pay(20000, '2026-03-20');
        $this->assertSame([], $reminders());
    }

    /** Pencereyle bulunan dağıtım, bütün geçmişten tek tek yapılan dağıtımla aynı olmalı. */
    public function test_random_histories_match_a_full_first_in_first_out_walk(): void
    {
        $rng = new Randomizer(new Mt19937(20261224));
        $overview = app(CardOverview::class);
        $line = app(CashLine::class);
        for ($i = 0; $i < 25; $i++) {
            $opening = $rng->getInt(-2, 2) * 40000;
            $dueDays = $rng->getInt(1, 31);
            $card = $this->card(['name' => "Kart {$i}", 'opening_balance' => (string) intdiv($opening, 100), 'statement_day' => $rng->getInt(1, 28), 'payment_due_days' => $dueDays]);
            $today = CarbonImmutable::parse('2026-03-01')->addDays($rng->getInt(0, 60));
            $this->travelTo($today->setTime(10, 0));
            $today = BusinessDate::today();
            $cycle = $card->statementCycle();
            $debts = $opening < 0 ? [['due' => null, 'open' => false, 'last' => false, 'minor' => -$opening]] : [];
            $charges = [];
            $credits = max(0, $opening);
            for ($n = $rng->getInt(0, 30); $n > 0; $n--) {
                $on = $today->subDays($rng->getInt(0, 200));
                $minor = $rng->getInt(1, 60000);
                $kind = $rng->getInt(0, 9);
                match (true) {
                    $kind < 5 => $this->spend($minor, $on->toDateString(), card: $card),
                    $kind === 5 => $this->spend($minor, $on->toDateString(), 'income', $card),
                    $kind === 6 => $this->pay($minor, $on->toDateString(), $card, out: true),
                    default => $this->pay($minor * 2, $on->toDateString(), $card),
                };
                if ($kind < 5 || $kind === 6) {
                    $charges[] = [$on->toDateString(), $minor];
                } else {
                    $credits += $kind === 5 ? $minor : $minor * 2;
                }
            }
            sort($charges);
            foreach ($charges as [$on, $minor]) {
                $closing = $cycle->closingFor(CarbonImmutable::parse($on, $today->getTimezone()));
                $debts[] = ['due' => $cycle->dueFor($closing), 'open' => $closing->toDateString() >= $today->toDateString(), 'last' => $closing->toDateString() === $cycle->lastClosing($today)->toDateString(), 'minor' => $minor];
            }

            $last = $carried = 0;
            $byDay = [];
            foreach ($debts as $d) {
                $covered = min($credits, $d['minor']);
                $credits -= $covered;
                $rest = $d['minor'] - $covered;
                $day = $d['due'] === null ? $today->toDateString() : max($today->toDateString(), $d['due']->toDateString());
                if ($rest > 0) {
                    $byDay[$day] = ($byDay[$day] ?? 0) + $rest;
                    $last += $d['last'] ? $rest : 0;
                    $carried += ! $d['last'] && ! $d['open'] ? $rest : 0;
                }
            }
            ksort($byDay);

            $row = $overview->forUser($this->user->id, $today)['cards'];
            $row = array_column($row, null, 'account_id')[$card->id];
            $this->assertSame([array_sum($byDay), $credits, $last, $carried], [$row['debt_minor'], $row['credit_minor'], $row['last_statement']['remaining_minor'], $row['carried_over_minor']], "Kart {$i}");
            $s = $row['last_statement'];
            $this->assertTrue($s['amount_minor'] < 0 || $s['amount_minor'] === $s['paid_minor'] + $s['remaining_minor'], "Kart {$i} ekstresi");
            $payments = array_filter($line->build($this->user->id, 'TRY', 70, $today)['payments'], fn (array $p) => $p['account_id'] === $card->id);
            $found = array_column($payments, 'amount_minor', 'date');
            ksort($found);
            $this->assertSame($byDay, $found, "Kart {$i} ödeme günleri");
            $card->update(['archived_at' => now()]);
        }
    }
}
