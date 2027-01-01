<?php

namespace Tests\Unit\Salary;

use App\Domain\Salary\Payroll;
use PHPUnit\Framework\TestCase;

/** Beklenen değerler Gelir Vergisi Genel Tebliği Seri No 319'un örnek tablolarından (Resmî Gazete 27.1.2022, 31732). */
class PayrollTest extends TestCase
{
    private const RULES_2022 = ['minimum' => 500_400, 'brackets' => [32_000 => 15, 70_000 => 20, 250_000 => 27, 880_000 => 35, 0 => 40]];

    /**
     * @param  array<int, int>  $gross  Ay => brüt, kuruş
     * @param  array<int, true>  $newJobs
     */
    private static function months(array $gross, array $newJobs = []): array
    {
        $months = [];
        foreach ($gross as $month => $minor) {
            $months[$month] = ['gross' => $minor, 'new_job' => isset($newJobs[$month])];
        }

        return $months;
    }

    /** Örnek 5: yıl boyunca 8.000 TL. */
    public function test_a_full_year_matches_the_official_table(): void
    {
        $rows = Payroll::year(self::RULES_2022, self::months(array_fill(1, 12, 800_000)));
        $this->assertSame([38_199, 38_199, 38_199, 38_199, 48_199, 72_199, 72_199, 62_063, 50_932, 50_932, 84_532, 98_532], array_column($rows, 'tax'));
        $this->assertSame([639_527, 639_527, 639_527, 639_527, 629_527, 605_527, 605_527, 615_663, 626_794, 626_794, 593_194, 579_194], array_column($rows, 'net'));
        $this->assertSame([2_274], array_values(array_unique(array_column($rows, 'stamp'))));
        $this->assertSame([15, 15, 15, 15, 20, 20, 20, 20, 20, 20, 27, 27], array_column($rows, 'rate'));
        $this->assertSame(['needed' => false, 'extra' => 0], Payroll::annualReturn(self::RULES_2022, $rows));
    }

    /** Örnek 7: 16 Eylül'de başlayan. İstisnanın matrahı takvimden değil, işe başlanan aydan sayılır. */
    public function test_starting_mid_year_counts_the_exemption_from_the_first_month(): void
    {
        $rows = Payroll::year(self::RULES_2022, self::months([9 => 500_000, 10 => 1_000_000, 11 => 1_000_000, 12 => 1_000_000]));
        $this->assertSame([0, 63_699, 63_699, 63_699], array_column($rows, 'tax'));
        $this->assertSame([425_000, 782_509, 782_509, 782_509], array_column($rows, 'net'));
    }

    /** Örnek 15: temmuzun ortasında iş değiştiren. Tebliğ temmuzu iki işverene böler; burada ikinci yarı ayrı bir aydır. */
    public function test_a_new_employer_starts_from_zero_and_the_return_collects_the_difference(): void
    {
        $gross = array_fill(1, 6, 1_500_000) + [7 => 750_000, 8 => 1_000_000] + array_fill(9, 5, 2_000_000);
        $rows = Payroll::year(self::RULES_2022, self::months($gross, [8 => true]));
        $this->assertSame([127_449, 127_449, 158_699, 191_199, 191_199, 236_699, 108_324], array_slice(array_column($rows, 'tax'), 0, 7));
        $this->assertSame([191_250, 191_250, 222_500, 255_000, 255_000, 300_500, 172_125, 127_500, 255_000, 307_500, 340_000, 385_500, 459_000], array_column($rows, 'computed'));
        $this->assertSame([8_287_500, 9_350_000], [$rows[7]['cumulative'], $rows[13]['cumulative']]);
        $this->assertSame(['needed' => true, 'extra' => 650_000], Payroll::annualReturn(self::RULES_2022, $rows));
    }

    public function test_the_minimum_wage_pays_no_tax_in_2027(): void
    {
        $rows = Payroll::year(Payroll::rules(2027), self::months(array_fill(1, 12, 4_296_600)));
        foreach ($rows as $row) {
            $this->assertSame([644_490, 0, 0, 3_652_110], [$row['premium'], $row['tax'], $row['stamp'], $row['net']]);
        }
        $this->assertNull(Payroll::rules(2028));
    }

    public function test_premium_stops_at_the_ceiling(): void
    {
        $rows = Payroll::year(Payroll::rules(2027), self::months([1 => 38_669_400, 2 => 50_000_000]));
        $this->assertSame([5_800_410, 5_800_410], array_column($rows, 'premium'));
    }

    public function test_high_wage_from_one_employer_needs_a_return_without_extra_tax(): void
    {
        $rows = Payroll::year(Payroll::rules(2027), self::months(array_fill(1, 12, 70_000_000)));
        $this->assertSame(['needed' => true, 'extra' => 0], Payroll::annualReturn(Payroll::rules(2027), $rows));
        $this->assertSame(40, $rows[12]['rate']);
    }
}
