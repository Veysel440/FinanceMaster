<?php

namespace Tests\Unit\Pension;

use App\Domain\Pension\PensionRules;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Bireysel emeklilik (ADR 0102): hak ediş, çıkış vergisi ve yıllık sınır. */
class PensionRulesTest extends TestCase
{
    #[DataProvider('days')]
    public function test_the_share_and_the_tax_follow_the_age_of_the_contract(string $day, int $vested, int $tax, ?string $next): void
    {
        $started = CarbonImmutable::parse('2020-02-29');
        $today = CarbonImmutable::parse($day);
        $this->assertSame(['vested' => $vested, 'tax' => $tax], PensionRules::rates($started, $today));
        $step = PensionRules::nextStep($started, $today);
        $this->assertSame($next, $step === null ? null : $step['on']->toDateString().' '.$step['vested']);
    }

    /** @return array<string, array{string, int, int, string|null}> */
    public static function days(): array
    {
        return [
            'üç yıldan bir gün önce' => ['2023-02-27', 0, 15, '2023-02-28 15'],
            'üç yıl' => ['2023-02-28', 15, 15, '2026-02-28 35'],
            'altı yıl' => ['2026-02-28', 35, 15, '2030-02-28 60'],
            'on yıldan bir gün önce' => ['2030-02-27', 35, 15, '2030-02-28 60'],
            'on yıl' => ['2030-02-28', 60, 10, null],
        ];
    }

    public function test_only_the_return_is_taxed(): void
    {
        // Hak edilen: 30.000 × %35 = 10.500. Getiri: 150.000 + 10.500 − 100.000 − 20.000 × %35 = 53.500; vergi %15 = 8.025.
        $this->assertSame(['vested' => 1_050_000, 'lost' => 1_950_000, 'tax' => 802_500, 'net' => 15_247_500], PensionRules::payout(10_000_000, 15_000_000, 2_000_000, 3_000_000, ['vested' => 35, 'tax' => 15]));
        $this->assertSame(['vested' => 3_000_000, 'lost' => 0, 'tax' => 300_000, 'net' => 17_700_000], PensionRules::payout(10_000_000, 15_000_000, 2_000_000, 3_000_000, PensionRules::RETIRED));
        // Zararda vergi yoktur.
        $this->assertSame(['vested' => 0, 'lost' => 100, 'tax' => 0, 'net' => 9_000], PensionRules::payout(10_000, 9_000, 120, 100, ['vested' => 0, 'tax' => 15]));
    }

    public function test_contributions_above_the_yearly_minimum_wage_do_not_count(): void
    {
        $this->assertSame(['state' => 480_000, 'cap' => 51_559_200, 'over' => 0], PensionRules::yearly(2_400_000, 2027));
        $this->assertSame(['state' => 10_311_840, 'cap' => 51_559_200, 'over' => 1], PensionRules::yearly(51_559_201, 2027));
        $this->assertSame(['state' => 480_000, 'cap' => null, 'over' => 0], PensionRules::yearly(2_400_000, 2050));
    }
}
