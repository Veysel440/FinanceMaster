<?php

namespace Tests\Unit\Card;

use App\Domain\Card\StatementCycle;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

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
        $cycle = new StatementCycle(15, 10);

        $this->assertSame($closing, $cycle->closingFor($this->d($date))->toDateString());
    }

    public function test_last_closing_and_due_date(): void
    {
        $cycle = new StatementCycle(15, 10);

        // Kesim günü bugünse açık dönem bugün kapanır; son kesilen bir öncekidir.
        $this->assertSame('2026-02-15', $cycle->lastClosing($this->d('2026-03-15'))->toDateString());
        $this->assertSame('2026-03-15', $cycle->lastClosing($this->d('2026-03-16'))->toDateString());
        $this->assertSame('2026-03-25', $cycle->dueFor($this->d('2026-03-15'))->toDateString());
        $this->assertSame('2026-02-16', $cycle->periodStart($this->d('2026-03-15'))->toDateString());
    }

    public function test_day_28_never_overflows_in_february(): void
    {
        $cycle = new StatementCycle(28, 10);

        $this->assertSame('2026-02-28', $cycle->closingFor($this->d('2026-02-01'))->toDateString());
        $this->assertSame('2026-03-28', $cycle->closingFor($this->d('2026-03-01'))->toDateString());
    }

    /** @return array<string, array{int, int}> */
    public static function invalid(): array
    {
        return ['gün 0' => [0, 10], 'gün 29' => [29, 10], 'süre 0' => [15, 0], 'süre 32' => [15, 32]];
    }

    #[DataProvider('invalid')]
    public function test_rejects_impossible_cycles(int $day, int $due): void
    {
        $this->expectException(InvalidArgumentException::class);
        new StatementCycle($day, $due);
    }
}
