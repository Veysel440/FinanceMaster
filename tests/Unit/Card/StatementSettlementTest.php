<?php

namespace Tests\Unit\Card;

use App\Domain\Card\StatementBalance;
use App\Domain\Card\StatementSettlement;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Ödemelerin en eski borçtan başlayarak dağıtılması (ADR 0069). */
class StatementSettlementTest extends TestCase
{
    /** @param  list<int>  $charged */
    private function settle(int $opening, array $charged, int $open, int $credits): StatementSettlement
    {
        $first = CarbonImmutable::parse('2026-01-15');

        return StatementSettlement::settle($opening, array_map(fn (int $minor, int $i) => [
            'closing' => $first->addMonths($i), 'due' => $first->addMonths($i)->addDays(10), 'charged' => $minor,
        ], $charged, array_keys($charged)), $open, $credits);
    }

    /** @return array{int, list<int>, int, int} */
    private function parts(StatementSettlement $s): array
    {
        return [$s->openingRemaining, array_map(fn (StatementBalance $b) => $b->remaining, $s->statements), $s->openRemaining, $s->creditSurplus];
    }

    /** @return array<string, array{int, list<int>, int, int, array{int, list<int>, int, int}}> */
    public static function cases(): array
    {
        return [
            'hiç borç yok' => [0, [0, 0], 0, 0, [0, [0, 0], 0, 0]],
            'kesimden önce tam ödeme (H1)' => [0, [100000], 0, 100000, [0, [0], 0, 0]],
            'ödenmemiş eski ekstre (H2)' => [0, [100000, 50000], 20000, 0, [0, [100000, 50000], 20000, 0]],
            'kısmi ödeme' => [0, [100000], 30000, 40000, [0, [60000], 30000, 0]],
            'birkaç ekstreye tek ödeme' => [0, [100000, 50000, 70000], 10000, 160000, [0, [0, 0, 60000], 10000, 0]],
            'fazla ödeme açık dönemden düşer' => [0, [100000], 30000, 110000, [0, [0], 20000, 0]],
            'açık dönemi de aşan artı bakiyedir' => [0, [100000], 30000, 150000, [0, [0], 0, 20000]],
            'devreden borç en önce kapanır' => [80000, [100000], 30000, 50000, [30000, [100000], 30000, 0]],
            'devreden borcu aşan ödeme ekstreye geçer' => [80000, [100000], 30000, 90000, [0, [90000], 30000, 0]],
            'ekstre yok, yalnızca devreden' => [80000, [], 0, 1, [79999, [], 0, 0]],
        ];
    }

    /**
     * @param  list<int>  $charged
     * @param  array{int, list<int>, int, int}  $expected
     */
    #[DataProvider('cases')]
    public function test_credits_are_applied_oldest_first(int $opening, array $charged, int $open, int $credits, array $expected): void
    {
        $settlement = $this->settle($opening, $charged, $open, $credits);

        $this->assertSame($expected, $this->parts($settlement));
        $this->assertSame($opening + array_sum($charged) + $open - $credits, $settlement->debt());
    }

    public function test_a_refund_is_a_credit_and_counts_once(): void
    {
        // 1.000 harcama, 300 iade, 500 ödeme: iade harcamayı küçültmez, yalnızca alacaktır.
        $settlement = $this->settle(0, [100000], 0, 30000 + 50000);

        $this->assertSame([100000, 20000], [$settlement->statements[0]->charged, $settlement->statements[0]->remaining]);
        $this->assertSame(20000, $settlement->debt());
    }

    public function test_statement_is_found_by_its_closing_day(): void
    {
        $settlement = $this->settle(0, [100, 200], 0, 50);

        $this->assertSame(50, $settlement->remainingFor(CarbonImmutable::parse('2026-01-15')));
        $this->assertSame(200, $settlement->remainingFor(CarbonImmutable::parse('2026-02-15')));
        $this->assertSame(0, $settlement->remainingFor(CarbonImmutable::parse('2026-03-15')));
    }

    public function test_every_split_adds_up_and_leaves_no_older_debt_behind_a_paid_one(): void
    {
        $rng = new Randomizer(new Mt19937(20261224));
        for ($i = 0; $i < 2000; $i++) {
            $amount = fn (): int => $rng->getInt(0, 3) === 0 ? 0 : $rng->getInt(1, 5_000_000);
            $charged = array_map(fn () => $amount(), array_fill(0, $rng->getInt(1, 6), 0));
            [$opening, $open, $credits] = [$amount(), $amount(), $rng->getInt(0, 20_000_000)];
            $settlement = $this->settle($opening, $charged, $open, $credits);

            $this->assertSame($opening + array_sum($charged) + $open - $credits, $settlement->debt());
            [$openingLeft, $left, $openLeft, $surplus] = $this->parts($settlement);
            $debts = array_map(null, [$opening, ...$charged, $open], [$openingLeft, ...$left, $openLeft]);
            $unpaid = false;
            foreach ($debts as [$full, $rest]) {
                $this->assertGreaterThanOrEqual(0, $rest);
                $this->assertLessThanOrEqual($full, $rest);
                if ($unpaid) {
                    $this->assertSame($full, $rest, 'Eskisi ödenmeden yenisine ödeme sayıldı.');
                }
                $unpaid = $unpaid || $rest > 0;
            }
            $this->assertTrue($surplus === 0 || ! $unpaid, 'Borç varken artı bakiye oluştu.');
            $this->assertGreaterThanOrEqual(0, $surplus);
        }
    }

    /** @return array<string, array{int, list<int>, int, int}> */
    public static function invalid(): array
    {
        return ['devreden' => [-1, [], 0, 0], 'ekstre' => [0, [-1], 0, 0], 'açık dönem' => [0, [], -1, 0], 'alacak' => [0, [], 0, -1]];
    }

    /** @param  list<int>  $charged */
    #[DataProvider('invalid')]
    public function test_negative_amounts_are_rejected(int $opening, array $charged, int $open, int $credits): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->settle($opening, $charged, $open, $credits);
    }

    public function test_statements_must_be_in_order(): void
    {
        $day = CarbonImmutable::parse('2026-01-15');
        $this->expectException(InvalidArgumentException::class);
        StatementSettlement::settle(0, [
            ['closing' => $day, 'due' => $day, 'charged' => 1], ['closing' => $day, 'due' => $day, 'charged' => 1],
        ], 0, 0);
    }
}
