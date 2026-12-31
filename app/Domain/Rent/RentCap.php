<?php

namespace App\Domain\Rent;

use Carbon\CarbonImmutable;

/**
 * Konut ve çatılı işyeri kirasında yasal artış tavanı (ADR 0085; Türk Borçlar Kanunu m. 344).
 * Oranlar yüzdenin yüzde biridir: 3113 = %31,13. Yalnızca tam sayı.
 */
final class RentCap
{
    /** m. 344: bu kadar yıl dolunca hâkim bedeli emsale göre de belirleyebilir. */
    public const COURT_YEARS = 5;

    /** m. 345: dava ya da yazılı bildirim yeni dönemden en az bu kadar gün önce. */
    public const NOTICE_DAYS = 30;

    /** 12 aylık ortalama, kendisinden önceki 12 aylık ortalamayla karşılaştırılır. */
    private const MONTHS = 24;

    private const START = 1_000_000_000;

    /** Endeks bundan büyürse tam sayı taşar; iki yılda 4.000 kat artış gerçek veri değildir. */
    private const MAX_LEVEL = 4_000_000_000_000;

    /**
     * TÜFE'nin on iki aylık ortalamalara göre değişimi, aylık değişimlerden. TÜİK gibi iki ondalığa yuvarlanır.
     *
     * @param  array<string, float>  $monthly  "2026-11" => 1.11 (yüzde, en çok dört ondalık)
     * @return int|null Gereken 23 aylık orandan biri eksikse null.
     */
    public static function rate(array $monthly, string $month): ?int
    {
        $cursor = CarbonImmutable::parse($month.'-01')->subMonths(self::MONTHS - 1);
        $level = self::START;
        $before = $level;
        $after = 0;
        for ($i = 1; $i < self::MONTHS; $i++) {
            $change = $monthly[$cursor->addMonths($i)->format('Y-m')] ?? null;
            if ($change === null) {
                return null;
            }
            $level = intdiv($level * (1_000_000 + (int) round($change * 10_000)) + 500_000, 1_000_000);
            if ($level > self::MAX_LEVEL) {
                return null;
            }
            $i < 12 ? $before += $level : $after += $level;
        }

        return max(0, intdiv(20_000 * $after + $before, 2 * $before) - 10_000);
    }

    /** En yüksek yeni kira, kuruş. Tavan aşılamaz: kuruşun altı atılır. */
    public static function amount(int $rent, int $rate): int
    {
        return $rent + intdiv($rent * $rate, 10_000);
    }
}
