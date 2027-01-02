<?php

namespace App\Domain\Salary;

use App\Domain\Money\IntegerMath;
use App\Domain\Money\TaxBrackets;

/**
 * Brüt maaştan net (ADR 0100): işçi primleri, gelir vergisi, damga vergisi ve asgari ücret istisnası.
 * Tutarlar kuruştur, tam sayıyla hesaplanır. Sıra ve örnekler: Gelir Vergisi Genel Tebliği Seri No 319.
 *
 * shortcut: SGK tavanını aşan ikramiye sonraki iki ayın primine taşınmaz (5510 m. 80); tavanın üstünde ikramiye alanlar sorarsa eklenir.
 *
 * @phpstan-type Rules array{minimum: int, brackets: array<int, int>}
 * @phpstan-type Row array{gross: int, premium: int, base: int, cumulative: int, rate: int, computed: int, exempt: int, tax: int, stamp: int, net: int, job: int}
 */
final class Payroll
{
    /** İşçinin payı, yüzde: SGK ve işsizlik. */
    private const PREMIUMS = [14, 1];

    /** SGK tavanı, aylık asgari ücretin katı (5510 m. 82). */
    private const CEILING = 9;

    /** Damga vergisi, yüz binde. */
    private const STAMP = 759;

    /**
     * minimum: aylık brüt asgari ücret, kuruş (günlük 1.432,20 TL × 30; Resmî Gazete 25.12.2026, 33471).
     * brackets: ücretlere uygulanan tarife, TL (Gelir Vergisi Genel Tebliği Seri No 337).
     */
    private const YEARS = [
        2027 => ['minimum' => 4_296_600, 'brackets' => [240_000 => 15, 500_000 => 20, 1_900_000 => 27, 6_700_000 => 35, 0 => 40]],
    ];

    /** @return Rules|null Yılın tutarları girilmemişse null. */
    public static function rules(int $year): ?array
    {
        return self::YEARS[$year] ?? null;
    }

    /**
     * @param  Rules  $rules
     * @param  array<int, array{gross: int, new_job: bool}>  $months  Ay => o ayın bütün brüt ödemesi; ödeme olmayan ay yazılmaz.
     * @return array<int, Row>
     */
    public static function year(array $rules, array $months): array
    {
        ['minimum' => $minimum, 'brackets' => $brackets] = $rules;
        $minimumBase = $minimum - self::premium($minimum);
        $cumulative = $minimumCumulative = $job = 0;
        $rows = [];
        foreach ($months as $month => ['gross' => $gross, 'new_job' => $newJob]) {
            if ($newJob && $rows !== []) {
                // Yeni işveren sıfır matrahla başlar; istisnanın matrahı da baştan sayılır (Tebliğ 311 m. 21, Tebliğ 319 örnek 15).
                $cumulative = $minimumCumulative = 0;
                $job++;
            }
            $premium = self::premium(min($gross, $minimum * self::CEILING));
            $base = $gross - $premium;
            $computed = TaxBrackets::tax($brackets, $cumulative + $base) - TaxBrackets::tax($brackets, $cumulative);
            $exempt = TaxBrackets::tax($brackets, $minimumCumulative + $minimumBase) - TaxBrackets::tax($brackets, $minimumCumulative);
            $cumulative += $base;
            $minimumCumulative += $minimumBase;
            $tax = max(0, $computed - $exempt);
            $stamp = IntegerMath::mulDiv(max(0, $gross - $minimum), self::STAMP, 100_000);
            $rows[$month] = [
                'gross' => $gross, 'premium' => $premium, 'base' => $base, 'cumulative' => $cumulative, 'rate' => TaxBrackets::rate($brackets, $cumulative),
                'computed' => $computed, 'exempt' => $computed - $tax, 'tax' => $tax, 'stamp' => $stamp, 'net' => $base - $tax - $stamp, 'job' => $job,
            ];
        }

        return $rows;
    }

    /**
     * Yıllık beyan (GVK 86/1-b): toplam dördüncü dilimi ya da ilk işveren dışındakiler ikinci dilimi aşarsa gerekir.
     * İlk işvereni çalışan seçer (Tebliğ 311 m. 19): en yüksek ücretli olan seçilmiş sayılır. `extra` martta doğan fark vergidir.
     *
     * @param  Rules  $rules
     * @param  array<int, Row>  $rows
     * @return array{needed: bool, extra: int}
     */
    public static function annualReturn(array $rules, array $rows): array
    {
        $jobs = [];
        foreach ($rows as $row) {
            $jobs[$row['job']] = ($jobs[$row['job']] ?? 0) + $row['base'];
        }
        $total = array_sum($jobs);
        $limits = array_keys($rules['brackets']);
        $needed = $total > $limits[3] * 100 || ($jobs !== [] && $total - max($jobs) > $limits[1] * 100);

        return ['needed' => $needed, 'extra' => $needed ? max(0, TaxBrackets::tax($rules['brackets'], $total) - array_sum(array_column($rows, 'computed'))) : 0];
    }

    private static function premium(int $gross): int
    {
        return array_sum(array_map(fn (int $percent) => IntegerMath::mulDiv($gross, $percent, 100), self::PREMIUMS));
    }
}
