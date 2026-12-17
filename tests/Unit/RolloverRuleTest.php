<?php

namespace Tests\Unit;

use App\Domain\Budget\RolloverMode;
use App\Domain\Budget\RolloverRule;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Devir hesabı (ADR 0041): artan, aşım, üst sınır, boş dönem ve başlangıç. */
class RolloverRuleTest extends TestCase
{
    /** @return array{limit: int, spent: int} */
    private static function m(int $limit, int $spent): array
    {
        return ['limit' => $limit, 'spent' => $spent];
    }

    public function test_months_are_walked_in_order(): void
    {
        $steps = (new RolloverRule(RolloverMode::Both, '2026-01'))->walk([
            '2026-03' => self::m(500000, 0), '2026-01' => self::m(500000, 420000), '2026-02' => self::m(500000, 610000),
        ]);
        $this->assertSame(['2026-01', '2026-02', '2026-03'], array_keys($steps));
        $this->assertSame([0, 80000, -30000], array_column($steps, 'carried'));
        $this->assertSame([80000, -30000, 470000], array_column($steps, 'next'));
    }

    /** @return iterable<string, array{RolloverMode, int|null, int, int}> */
    public static function closings(): iterable
    {
        yield 'artan' => [RolloverMode::Surplus, null, 100, 100];
        yield 'artan modunda aşım kalır' => [RolloverMode::Surplus, null, -100, 0];
        yield 'aşım düşülür' => [RolloverMode::Both, null, -100, -100];
        yield 'üst sınır artanı keser' => [RolloverMode::Both, 60, 100, 60];
        yield 'üst sınırın altı' => [RolloverMode::Surplus, 60, 59, 59];
        yield 'üst sınır aşımı kesmez' => [RolloverMode::Both, 60, -100, -100];
        yield 'sıfır' => [RolloverMode::Both, 60, 0, 0];
    }

    #[DataProvider('closings')]
    public function test_closing(RolloverMode $mode, ?int $cap, int $left, int $next): void
    {
        $this->assertSame($next, (new RolloverRule($mode, '2026-01', $cap))->next($left));
    }

    public function test_missing_month_ends_the_chain_and_year_end_does_not(): void
    {
        $steps = (new RolloverRule(RolloverMode::Both, '2025-11'))->walk([
            '2025-10' => self::m(100, 0), '2025-11' => self::m(100, 10), '2025-12' => self::m(100, 20), '2026-01' => self::m(100, 30),
            '2026-03' => self::m(100, 500), '2026-04' => self::m(100, 0),
        ]);
        $this->assertSame(
            ['2025-11' => 0, '2025-12' => 90, '2026-01' => 170, '2026-03' => 0, '2026-04' => -400],
            array_map(fn (array $s) => $s['carried'], $steps),
        );
    }

    public function test_without_cap_nothing_is_lost_or_created(): void
    {
        mt_srand(41);
        for ($round = 0; $round < 200; $round++) {
            $months = [];
            $balance = 0;
            foreach (range(1, 12) as $m) {
                $months[sprintf('2026-%02d', $m)] = $month = self::m(mt_rand(1, 1000000), mt_rand(0, 2000000));
                $balance += $month['limit'] - $month['spent'];
            }
            $steps = (new RolloverRule(RolloverMode::Both, '2026-01'))->walk($months);
            $this->assertSame($balance, end($steps)['next']);
        }
    }

    /** @return iterable<string, array{string, int|null}> */
    public static function invalid(): iterable
    {
        yield 'üst sınır sıfır' => ['2026-01', 0];
        yield 'ay yok' => ['2026-13', null];
        yield 'gün yazılmış' => ['2026-01-01', null];
    }

    #[DataProvider('invalid')]
    public function test_invalid_rule_is_refused(string $starts, ?int $cap): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RolloverRule(RolloverMode::Both, $starts, $cap);
    }
}
