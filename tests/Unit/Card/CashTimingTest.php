<?php

namespace Tests\Unit\Card;

use App\Domain\Card\StatementCycle;
use App\Services\Cards\CashTiming;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class CashTimingTest extends TestCase
{
    private CarbonImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->today = CarbonImmutable::parse('2026-12-10');
    }

    /** @return list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}> */
    private function flat(int $days, int $minor = 0): array
    {
        return array_map(fn (int $d) => [
            'date' => $this->today->addDays($d)->toDateString(),
            'expected_minor' => $minor, 'low_minor' => $minor - 1, 'high_minor' => $minor + 1,
        ], range(0, $days - 1));
    }

    public function test_due_day_follows_the_statement(): void
    {
        $timing = new CashTiming($this->today);
        $cycle = StatementCycle::fixed(15, 10);

        // 15 Aralık ekstresi → 25 Aralık; 16 Aralık sonraki ekstreye girer → 25 Ocak.
        $this->assertSame(15, $timing->dueDay($cycle, $this->today->addDays(5)));
        $this->assertSame(46, $timing->dueDay($cycle, $this->today->addDays(6)));
    }

    public function test_card_without_a_statement_day_pays_at_once(): void
    {
        $timing = new CashTiming($this->today);

        $this->assertSame(3, $timing->dueDay(null, $this->today->addDays(3)));
        $this->assertSame(0, $timing->dueDay(null, $this->today->subDays(3)));
    }

    public function test_deferred_amount_returns_until_the_due_day(): void
    {
        $timing = new CashTiming($this->today);
        $timing->defer(500, 1, 3);
        $timing->defer(900, 2, 2);

        $points = $timing->apply($this->flat(5));

        $this->assertSame([0, 500, 500, 0, 0], array_column($points, 'expected_minor'));
        $this->assertSame([-1, 499, 499, -1, -1], array_column($points, 'low_minor'));
        $this->assertSame([1, 501, 501, 1, 1], array_column($points, 'high_minor'));
    }

    public function test_payments_add_up_and_later_ones_are_ignored(): void
    {
        $points = CashTiming::pay($this->flat(4, 1000), [['day' => 1, 'minor' => 100], ['day' => 1, 'minor' => 50], ['day' => 3, 'minor' => 25], ['day' => 9, 'minor' => 999]]);

        $this->assertSame([1000, 850, 850, 825], array_column($points, 'expected_minor'));
    }
}
