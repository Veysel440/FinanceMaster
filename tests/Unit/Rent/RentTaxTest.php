<?php

namespace Tests\Unit\Rent;

use App\Domain\Rent\RentTax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Kira vergisi (ADR 0091): Resmî Gazete'deki tarife ve hesap sırası. */
class RentTaxTest extends TestCase
{
    /** Tebliğin kendi yazdığı ara toplamlar: "400.000 TL'nin 190.000 TL'si için 28.500 TL". */
    #[DataProvider('brackets')]
    public function test_the_tariff_matches_the_official_running_totals(int $year, int $base, int $tax): void
    {
        $this->assertSame($tax * 100, RentTax::tax($year, $base * 100));
    }

    /** @return list<array{int, int, int}> */
    public static function brackets(): array
    {
        return [
            [2026, 0, 0], [2026, 190_000, 28_500], [2026, 400_000, 70_500], [2026, 1_000_000, 232_500], [2026, 5_300_000, 1_737_500], [2026, 5_300_100, 1_737_540],
            [2027, 240_000, 36_000], [2027, 500_000, 88_000], [2027, 1_270_000, 295_900], [2027, 6_700_000, 2_196_400], [2027, 6_700_100, 2_196_440],
        ];
    }

    public function test_the_exemption_comes_off_before_the_lump_expense(): void
    {
        $this->assertSame([
            'exemption' => 58_000_00, 'rest' => 302_000_00, 'expense' => 45_300_00, 'base' => 256_700_00,
            'tax' => 41_840_00, 'first' => 20_920_00, 'second' => 20_920_00, 'stamp' => 1_520_50,
        ], RentTax::estimate(2026, 360_000_00, true));
        $this->assertSame([0, 54_000_00, 306_000_00, 51_700_00], array_values(array_intersect_key(
            RentTax::estimate(2026, 360_000_00, false), array_flip(['exemption', 'expense', 'base', 'tax']))));
    }

    /** Gelir İdaresi'nin örneği: 120.000 giderin 480.000 kirada istisna dışına düşen kısmı. Oran aynı, istisna 2026'nın. */
    public function test_actual_expenses_are_deducted_only_for_the_taxed_part(): void
    {
        $expense = fn (int $gross, int $actual, bool $exempt = true) => RentTax::estimate(2026, $gross, $exempt, $actual)['expense'];
        $this->assertSame(105_500_00, $expense(480_000_00, 120_000_00));
        $this->assertSame(120_000_00, $expense(480_000_00, 120_000_00, false));
        $this->assertSame(422_000_00, $expense(480_000_00, 999_999_00));
        $this->assertSame(0, $expense(480_000_00, 0));
        $this->assertSame(0, $expense(0, 5));
        $this->assertGreaterThan(0, $expense(20 * 99_999_999_999, 2000 * 99_999_999_999));
    }

    public function test_an_odd_kurus_goes_to_the_first_instalment_and_nothing_is_lost(): void
    {
        foreach ([58_000_01, 58_000_07, 123_456_79, 999_999_99] as $gross) {
            $e = RentTax::estimate(2026, $gross, true);
            $this->assertSame($gross, $e['exemption'] + $e['expense'] + $e['base']);
            $this->assertSame($e['tax'], $e['first'] + $e['second']);
            $this->assertContains($e['first'] - $e['second'], [0, 1]);
        }
        $this->assertSame(0, RentTax::estimate(2026, 40_000_00, true)['tax']);
    }

    public function test_the_largest_total_does_not_overflow(): void
    {
        // En çok 20 ev, ev başına 999.999.999,99 TL.
        $this->assertGreaterThan(0, RentTax::estimate(2026, 20 * 99_999_999_999, false)['tax']);
    }
}
