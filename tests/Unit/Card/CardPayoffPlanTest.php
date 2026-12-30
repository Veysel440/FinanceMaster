<?php

namespace Tests\Unit\Card;

use App\Domain\Card\CardPayoffPlan;
use App\Domain\Card\CardRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Kart borcu planı (ADR 0084). Beklenen değerler elle hesaplanmıştır. */
class CardPayoffPlanTest extends TestCase
{
    /**
     * @param  array<int, int>|int  $statements
     * @return array{id: int, limit: int, rate: int|null, statements: array<int, int>}
     */
    private function card(array|int $statements, int $limit = 50_000_00, ?int $rate = null, int $id = 1): array
    {
        return ['id' => $id, 'limit' => $limit, 'rate' => $rate, 'statements' => is_int($statements) ? [$statements] : $statements];
    }

    /** @return array<string, array{int, int}> */
    public static function rates(): array
    {
        return [
            '40 bin altı' => [39_999_99, 308], '40 bin' => [40_000_00, 358],
            '200 bin' => [200_000_00, 358], '200 bin üstü' => [200_000_01, 408],
        ];
    }

    #[DataProvider('rates')]
    public function test_highest_rate_follows_the_statement(int $statement, int $rate): void
    {
        $this->assertSame($rate, CardRules::maxRate($statement));
    }

    /** @return array<string, array{int, int, int}> */
    public static function minimums(): array
    {
        return [
            '100 bin limit' => [10_000_00, 100_000_00, 2_000_00], '100 bin üstü' => [10_000_00, 100_000_01, 3_000_00],
            '200 bin limit' => [10_000_00, 200_000_00, 3_000_00], '200 bin üstü' => [10_000_00, 200_000_01, 4_000_00],
            'kuruş yukarı' => [1_000_01, 50_000_00, 200_01], 'küçük borç' => [450_00, 50_000_00, 100_00], 'çok küçük borç' => [60_00, 50_000_00, 60_00],
            'borç yok' => [0, 50_000_00, 0],
        ];
    }

    #[DataProvider('minimums')]
    public function test_minimum_payment_follows_the_limit(int $statement, int $limit, int $minimum): void
    {
        $this->assertSame($minimum, CardRules::minimumPayment($statement, $limit));
    }

    public function test_full_payment_costs_no_interest(): void
    {
        $this->assertSame(
            ['months' => 1, 'interest' => 0, 'first' => [1 => 10_000_00], 'finished' => [1 => 1], 'payments' => [[1 => 10_000_00]], 'balances' => [0], 'short' => null],
            CardPayoffPlan::run([$this->card(10_000_00)], 10_000_00),
        );
    }

    /** 10.000 − 6.000 = 4.000; bir aylık faiz 4.000 × %3,08 × 1,30 = 160,16. */
    public function test_interest_and_tax_run_on_what_is_left(): void
    {
        $this->assertSame(
            ['months' => 2, 'interest' => 160_16, 'first' => [1 => 6_000_00], 'finished' => [1 => 2], 'payments' => [[1 => 6_000_00], [1 => 4_160_16]], 'balances' => [4_000_00, 0], 'short' => null],
            CardPayoffPlan::run([$this->card(10_000_00)], 6_000_00),
        );
        // Kendi oranı: 4.000 × %2 × 1,30 = 104.
        $this->assertSame(104_00, CardPayoffPlan::run([$this->card(10_000_00, rate: 200)], 6_000_00)['interest']);
        $this->assertSame(0, CardPayoffPlan::run([$this->card(10_000_00, rate: 0)], 6_000_00)['interest']);
    }

    /** Sonraki ayın taksiti o ay eklenir: faizli borç 2. ayda kapanır, son taksit 4. ayda ödenir. */
    public function test_installments_join_in_their_month(): void
    {
        $run = CardPayoffPlan::run([$this->card([10_000_00, 1_000_00, 1_000_00, 1_000_00])], 6_000_00);

        $this->assertSame([4, 160_16], [$run['months'], $run['interest']]);
        // Kalan borç, sonraki ayların taksitlerini de sayar.
        $this->assertSame([7_000_00, 2_000_00, 1_000_00, 0], $run['balances']);
        // Hepsi ilk ay ödense de bekleyen taksitler kendi ayında ödenir.
        $run = CardPayoffPlan::run([$this->card([1_000_00, 1_000_00, 0, 1_000_00]), $this->card(500_00, id: 2)], 6_000_00);
        $this->assertSame([4, 0, [1 => 4, 2 => 1]], [$run['months'], $run['interest'], $run['finished']]);
    }

    /** Ay içinde yapılan ödeme ikinci kez istenmez; faiz yine kalan borca işler. */
    public function test_a_payment_already_made_this_month_counts(): void
    {
        $before = CardPayoffPlan::run([$this->card([0 => 10_000_00])], 6_000_00);
        $after = CardPayoffPlan::run([[...$this->card([0 => 4_000_00]), 'paid' => 6_000_00]], 6_000_00);
        $this->assertSame([[1 => 0], $before['balances'], $before['interest']], [$after['first'], $after['balances'], $after['interest']]);
        // Yarısı ödendi: kalanı istenir. Fazlası ödendi: eksiye düşmez.
        $this->assertSame([1 => 3_000_00], CardPayoffPlan::run([[...$this->card([0 => 7_000_00]), 'paid' => 3_000_00]], 6_000_00)['first']);
        $this->assertSame([1 => 0], CardPayoffPlan::run([[...$this->card([0 => 1_000_00]), 'paid' => 9_000_00]], 6_000_00)['first']);
        // Yalnızca asgari: ekstrenin tamamına göre bulunur, ödenen düşülür.
        $this->assertSame([1 => 1_000_00], CardPayoffPlan::run([[...$this->card([0 => 9_000_00]), 'paid' => 1_000_00]], null)['first']);
    }

    public function test_extra_money_follows_the_given_order(): void
    {
        $cards = [$this->card(5_000_00, id: 2), $this->card(10_000_00, id: 1)];
        // Asgariler 1.000 + 2.000; kalan 3.000 önce ilk karta.
        $this->assertSame([2 => 4_000_00, 1 => 2_000_00], CardPayoffPlan::run($cards, 6_000_00)['first']);
        $this->assertSame([1 => 5_000_00, 2 => 1_000_00], CardPayoffPlan::run(array_reverse($cards), 6_000_00)['first']);
    }

    public function test_an_amount_below_the_minimum_is_reported_with_its_month(): void
    {
        $this->assertSame(['month' => 0, 'needed' => 20_000_00], CardPayoffPlan::run([$this->card(100_000_00, 100_000_00)], 19_999_99)['short']);
        $this->assertSame(['month' => 2, 'needed' => 10_000_00], CardPayoffPlan::run([$this->card([1_000_00, 0, 50_000_00])], 9_000_00)['short']);
    }

    public function test_random_debts_end_and_paying_more_never_costs_more(): void
    {
        mt_srand(84);
        for ($i = 0; $i < 60; $i++) {
            $cards = [];
            for ($id = mt_rand(1, 3); $id > 0; $id--) {
                $cards[] = $this->card([mt_rand(0, 300_000_00), mt_rand(0, 20_000_00), mt_rand(0, 5_000_00)], mt_rand(20_000_00, 400_000_00), id: $id);
            }
            $least = CardPayoffPlan::leastMonthly($cards);
            $this->assertNotNull(CardPayoffPlan::run($cards, $least - 1)['short']);

            $minimum = CardPayoffPlan::run($cards, null);
            $before = [$minimum['months'], $minimum['interest']];
            foreach ([$least, $least + 5_000_00, $least + 50_000_00] as $monthly) {
                $run = CardPayoffPlan::run($cards, $monthly);
                $this->assertNull($run['short']);
                $this->assertLessThanOrEqual($before[0], $run['months']);
                $this->assertLessThanOrEqual($before[1], $run['interest']);
                $this->assertSame(min($monthly, array_sum(array_map(fn ($c) => $c['statements'][0], $cards))), array_sum($run['first']));
                $before = [$run['months'], $run['interest']];
            }
        }
    }
}
