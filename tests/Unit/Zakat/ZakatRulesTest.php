<?php

namespace Tests\Unit\Zakat;

use App\Domain\Zakat\ZakatRules;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** Zekât kuralları (ADR 0102). */
class ZakatRulesTest extends TestCase
{
    public function test_the_nisab_is_80_18_grams_and_zakat_one_fortieth(): void
    {
        // Gramı 7.000 TL.
        $this->assertSame(561_260_00, ZakatRules::nisab(7_000_0000));
        $this->assertSame([14_031_50, 0, 1], [ZakatRules::amount(561_260_00), ZakatRules::amount(0), ZakatRules::amount(40)]);
    }

    public function test_the_year_is_lunar_and_never_late(): void
    {
        $start = CarbonImmutable::parse('2024-04-10');
        // Diyanet takviminde 1 Şevval: 2025-03-30, 2026-03-20, 2027-03-09, 2028-02-26, 2029-02-14, 2030-02-04.
        $this->assertSame(['2025-03-30', '2026-03-19', '2027-03-09', '2028-02-26', '2029-02-14', '2030-02-04'], array_map(fn (int $n) => ZakatRules::dueOn($start, $n)->toDateString(), range(1, 6)));
    }

    public function test_the_next_day_follows_the_last_settled_one(): void
    {
        $start = CarbonImmutable::parse('2024-04-10');
        $this->assertSame('2025-03-30', ZakatRules::next($start, null)->toDateString());
        $this->assertSame('2026-03-19', ZakatRules::next($start, CarbonImmutable::parse('2025-03-30'))->toDateString());
        // Yeni başlangıç, kesinleşen son yıldan sonra.
        $this->assertSame('2027-05-21', ZakatRules::next(CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-03-19'))->toDateString());
    }
}
