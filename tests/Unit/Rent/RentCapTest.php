<?php

namespace Tests\Unit\Rent;

use App\Domain\Rent\RentCap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Kira tavanı (ADR 0085): TÜFE'nin on iki aylık ortalamalara göre değişimi ve kuruş. */
class RentCapTest extends TestCase
{
    /** TCMB'nin yayımladığı aylık değişimler, 2023-12'den. */
    private const MONTHLY = [
        2.93, 6.70, 4.53, 3.16, 3.18, 3.37, 1.64, 3.23, 2.47, 2.97, 2.88, 2.24, 1.03, 5.03, 2.27, 2.46, 3.00, 1.53,
        1.37, 2.06, 2.04, 3.23, 2.55, 0.87, 0.89, 4.84, 2.96, 1.94, 4.18, 1.71, 0.99, 1.78, 1.84, 1.84, 2.58, 1.11,
    ];

    /** @return array<string, float> */
    public static function monthly(): array
    {
        $rates = [];
        foreach (self::MONTHLY as $i => $change) {
            $month = 11 + $i;
            $rates[sprintf('%d-%02d', 2023 + intdiv($month, 12), $month % 12 + 1)] = $change;
        }

        return $rates;
    }

    /** @return array<string, array{string, int}> Açıklanan "on iki aylık ortalamalara göre değişim". */
    public static function published(): array
    {
        return [
            '2025-11' => ['2025-11', 3591], '2025-12' => ['2025-12', 3488], '2026-01' => ['2026-01', 3398], '2026-02' => ['2026-02', 3339],
            '2026-04' => ['2026-04', 3243], '2026-05' => ['2026-05', 3224], '2026-06' => ['2026-06', 3203], '2026-07' => ['2026-07', 3190],
            '2026-08' => ['2026-08', 3179], '2026-09' => ['2026-09', 3149], '2026-10' => ['2026-10', 3123], '2026-11' => ['2026-11', 3113],
        ];
    }

    #[DataProvider('published')]
    public function test_the_rate_matches_the_published_one(string $month, int $rate): void
    {
        $this->assertSame($rate, RentCap::rate(self::monthly(), $month));
    }

    /** Aylık oranlar iki ondalıkla yayımlanır; bu ay sınırda kalır: açıklanan %32,82. */
    public function test_rounding_can_differ_by_one_hundredth(): void
    {
        $this->assertEqualsWithDelta(3282, RentCap::rate(self::monthly(), '2026-03'), 1);
    }

    public function test_there_is_no_rate_when_a_month_is_missing(): void
    {
        $rates = self::monthly();
        $this->assertNull(RentCap::rate($rates, '2026-12'));
        $this->assertNull(RentCap::rate($rates, '2025-09'), '24 ay yok');
        $this->assertNotNull(RentCap::rate($rates, '2025-10'));
        unset($rates['2025-06']);
        $this->assertNull(RentCap::rate($rates, '2026-11'));
    }

    public function test_extreme_data_does_not_overflow_and_falling_prices_give_no_increase(): void
    {
        $months = array_keys(self::monthly());
        $this->assertNull(RentCap::rate(array_fill_keys($months, 100.0), '2026-11'));
        $this->assertSame(0, RentCap::rate(array_fill_keys($months, -1.0), '2026-11'));
        $this->assertSame(0, RentCap::rate(array_fill_keys($months, 0.0), '2026-11'));
    }

    public function test_the_highest_rent_never_exceeds_the_cap(): void
    {
        $this->assertSame(24_259_05, RentCap::amount(18_500_00, 3113));
        // 100,01 × 1,3113 = 131,143113 → 131,14.
        $this->assertSame(131_14, RentCap::amount(100_01, 3113));
        $this->assertSame(1, RentCap::amount(1, 9_999));
        $this->assertSame(99_999_999_999 * 3, RentCap::amount(99_999_999_999, 20_000));
    }
}
