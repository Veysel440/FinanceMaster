<?php

namespace Tests\Unit\Calendar;

use App\Domain\Calendar\BusinessDays;
use App\Domain\Calendar\TurkishHolidays;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BusinessDaysTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function days(): array
    {
        return [
            'iş günü kalır' => ['2026-12-24', '2026-12-24'],
            'cumartesi' => ['2026-12-26', '2026-12-28'],
            'yılbaşı ve hafta sonu' => ['2027-01-01', '2027-01-04'],
            'ulusal bayram' => ['2026-10-29', '2026-10-30'],
            'arife iş günüdür' => ['2026-05-26', '2026-05-26'],
            'Kurban Bayramı 2026' => ['2026-05-27', '2026-06-01'],
            'Ramazan Bayramı 2026, 1. gün cuma' => ['2026-03-20', '2026-03-23'],
            'Kurban Bayramı 2027, ardından 19 Mayıs' => ['2027-05-15', '2027-05-20'],
            'Ramazan Bayramı 2030' => ['2030-02-04', '2030-02-07'],
            'tablo dışı yılda ulusal gün' => ['2031-10-29', '2031-10-30'],
        ];
    }

    #[DataProvider('days')]
    public function test_moves_to_the_next_business_day(string $day, string $expected): void
    {
        $this->assertSame($expected, BusinessDays::onOrAfter(CarbonImmutable::parse($day))->toDateString());
    }

    /** Diyanet tablosundaki gün adları; yazım hatasını yakalar. */
    public function test_the_table_matches_the_published_weekdays(): void
    {
        $weekdays = fn (array $days) => array_map(fn (string $d) => CarbonImmutable::parse($d)->dayOfWeekIso, $days);

        $this->assertSame([3, 7, 5, 2, 6, 3, 1], $weekdays(TurkishHolidays::RAMADAN));
        $this->assertSame([7, 5, 3, 7, 5, 2, 6], $weekdays(TurkishHolidays::SACRIFICE));
        foreach ([TurkishHolidays::RAMADAN, TurkishHolidays::SACRIFICE] as $days) {
            $this->assertSame(range(TurkishHolidays::RELIGIOUS_FROM, TurkishHolidays::RELIGIOUS_UNTIL), array_map(fn (string $d) => (int) substr($d, 0, 4), $days));
        }
    }

    /** Son ödeme en çok 15 gün kayar varsayımı (StatementCycle::MAX_REACH). */
    public function test_closed_runs_are_short(): void
    {
        for ($day = CarbonImmutable::parse('2024-01-01'), $longest = 0; $day->year <= 2031; $day = $day->addDay()) {
            $longest = max($longest, (int) $day->diffInDays(BusinessDays::onOrAfter($day)));
        }
        $this->assertLessThanOrEqual(10, $longest);
    }
}
