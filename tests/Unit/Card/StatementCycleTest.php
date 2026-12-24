<?php

namespace Tests\Unit\Card;

use App\Domain\Card\CycleRule;
use App\Domain\Card\DueShift;
use App\Domain\Card\StatementCycle;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class StatementCycleTest extends TestCase
{
    private function d(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }

    /** @return array<string, array{string, string}> */
    public static function closings(): array
    {
        return [
            'kesimden önce' => ['2026-03-10', '2026-03-15'],
            'kesim günü dahil' => ['2026-03-15', '2026-03-15'],
            'kesimden sonra bir sonraki ay' => ['2026-03-16', '2026-04-15'],
            'yıl sonu devri' => ['2026-12-20', '2027-01-15'],
            'şubat sonu' => ['2026-02-28', '2026-03-15'],
        ];
    }

    #[DataProvider('closings')]
    public function test_spending_lands_on_the_right_statement(string $date, string $closing): void
    {
        $cycle = StatementCycle::fixed(15, 10);

        $this->assertSame($closing, $cycle->closingFor($this->d($date))->toDateString());
    }

    public function test_last_closing_and_due_date(): void
    {
        $cycle = StatementCycle::fixed(15, 10);

        // Kesim günü bugünse açık dönem bugün kapanır; son kesilen bir öncekidir.
        $this->assertSame('2026-02-15', $cycle->lastClosing($this->d('2026-03-15'))->toDateString());
        $this->assertSame('2026-03-15', $cycle->lastClosing($this->d('2026-03-16'))->toDateString());
        $this->assertSame('2026-03-25', $cycle->dueFor($this->d('2026-03-15'))->toDateString());
        $this->assertSame('2026-02-16', $cycle->periodStart($this->d('2026-03-15'))->toDateString());
    }

    public function test_day_28_never_overflows_in_february(): void
    {
        $cycle = StatementCycle::fixed(28, 10);

        $this->assertSame('2026-02-28', $cycle->closingFor($this->d('2026-02-01'))->toDateString());
        $this->assertSame('2026-03-28', $cycle->closingFor($this->d('2026-03-01'))->toDateString());
    }

    public function test_day_31_closes_on_the_last_day_of_short_months(): void
    {
        $cycle = StatementCycle::fixed(31, 10);
        $closings = [];
        for ($c = $this->d('2028-01-31'); count($closings) < 5; $c = $cycle->nextClosing($c)) {
            $closings[] = $c->toDateString();
        }

        $this->assertSame(['2028-01-31', '2028-02-29', '2028-03-31', '2028-04-30', '2028-05-31'], $closings);
        $this->assertSame('2026-02-28', StatementCycle::fixed(29, 10)->closingFor($this->d('2026-02-05'))->toDateString());
        $this->assertSame('2027-01-31', $cycle->lastClosing($this->d('2027-02-28'))->toDateString());
        $this->assertSame('2027-03-01', $cycle->periodStart($this->d('2027-03-31'))->toDateString());
    }

    public function test_a_change_leaves_closed_statements_alone(): void
    {
        $cycle = new StatementCycle([
            new CycleRule($this->d('2026-01-01'), 15, 10),
            new CycleRule($this->d('2026-03-17'), 20, 5, DueShift::After),
        ]);

        $this->assertSame(['2026-02-15', '2026-03-15'], [$cycle->closingFor($this->d('2026-02-01'))->toDateString(), $cycle->closingFor($this->d('2026-03-10'))->toDateString()]);
        $this->assertSame(['2026-03-16', '2026-03-20'], [$cycle->periodStart($this->d('2026-03-20'))->toDateString(), $cycle->closingFor($this->d('2026-03-16'))->toDateString()]);
        // 15 Mart ekstresi eski süreyle; 20 Mart'ınki 25 Mart, 20 Haziran'ınki tatil olmayan Perşembe.
        $this->assertSame(['2026-03-25', '2026-03-25', '2026-06-25'], array_map(fn (string $c) => $cycle->dueFor($this->d($c))->toDateString(), ['2026-03-15', '2026-03-20', '2026-06-20']));
        $this->assertSame(['2026-03-15', '2026-03-20'], array_map(fn (CarbonImmutable $c) => $c->toDateString(), $cycle->closingsDueBetween($this->d('2026-03-25'), $this->d('2026-03-25'))));
    }

    /** Rastgele ayar geçmişlerinde dönemler günleri boşluksuz ve örtüşmeden böler. */
    public function test_periods_partition_every_day(): void
    {
        $random = new Randomizer(new Mt19937(73));
        for ($round = 0; $round < 60; $round++) {
            $from = $this->d('2027-01-01');
            $rules = [];
            for ($i = $random->getInt(1, 4); $i > 0; $i--) {
                $rules[] = new CycleRule($from, $random->getInt(1, 31), $random->getInt(1, 31), $random->getInt(0, 1) ? DueShift::After : DueShift::None);
                $from = $from->addDays($random->getInt(1, 90));
            }
            $cycle = new StatementCycle($rules);
            $closing = $cycle->closingFor($this->d('2026-11-20'));
            for ($day = $closing->addDay(); $day < $this->d('2028-04-01'); $day = $day->addDay()) {
                $next = $cycle->closingFor($day);
                $this->assertTrue($next >= $day);
                $this->assertSame($closing->toDateString(), $cycle->lastClosing($day)->toDateString(), $cycle->key.' '.$day);
                $this->assertSame($closing->addDay()->toDateString(), $cycle->periodStart($next)->toDateString());
                if ($next->equalTo($day)) {
                    $closing = $day;
                }
            }
        }
    }

    /** @return array<string, array{int, int}> */
    public static function invalid(): array
    {
        return ['gün 0' => [0, 10], 'gün 32' => [32, 10], 'süre 0' => [15, 0], 'süre 32' => [15, 32]];
    }

    #[DataProvider('invalid')]
    public function test_rejects_impossible_cycles(int $day, int $due): void
    {
        $this->expectException(InvalidArgumentException::class);
        StatementCycle::fixed($day, $due);
    }
}
