<?php

namespace App\Domain\Deposit;

use App\Domain\Money\IntegerMath;
use Carbon\CarbonImmutable;

/**
 * Vadeli hesabın getirisi, yasal vergi kesintisi ve güvence sınırı (ADR 0095).
 * Tutarlar alt birim, oranlar yüzdenin yüzde biridir (%17,5 → 1750). Tam sayıyla hesaplanır.
 */
final class DepositRules
{
    private const DAYS_IN_YEAR = 365;

    /**
     * Açılış ya da yenileme gününe göre, yeniden eskiye: [6 aya kadar, 1 yıla kadar, daha uzun].
     * Daha eski günlerin oranı yazılmadı; kullanıcıya sorulur.
     */
    private const TAX = [
        'TRY' => ['2025-07-09' => [1750, 1500, 1000]],
        'USD' => ['2023-06-28' => [2500, 2500, 2500]],
        'EUR' => ['2023-06-28' => [2500, 2500, 2500]],
    ];

    /** TMSF güvence sınırı, TL; her yıl aralıkta yeniden belirlenir. */
    private const GUARANTEE = [2026 => 1_200_000, 2027 => 1_600_000];

    public static function legalTax(string $currency, CarbonImmutable $opened, CarbonImmutable $matures): ?int
    {
        foreach (self::TAX[$currency] ?? [] as $since => $rates) {
            if ($opened->toDateString() >= $since) {
                return $rates[match (true) {
                    $matures->lte($opened->addMonthsNoOverflow(6)) => 0,
                    $matures->lte($opened->addYearNoOverflow()) => 1,
                    default => 2,
                }];
            }
        }

        return null;
    }

    /**
     * Basit faiz: anapara × oran × gün ÷ 365; faiz ve vergi ayrı ayrı yarım yukarı yuvarlanır.
     *
     * @return array{gross: int, tax: int, net: int}
     */
    public static function earnings(int $principal, int $rate, int $days, int $taxRate): array
    {
        $gross = IntegerMath::mulDiv($principal, $rate * $days, self::DAYS_IN_YEAR * 10_000);
        $tax = IntegerMath::mulDiv($gross, $taxRate, 10_000);

        return ['gross' => $gross, 'tax' => $tax, 'net' => $gross - $tax];
    }

    /** @return array{year: int, limit: int} Yılın sınırı kuruş olarak; henüz yazılmadıysa bilinen son yılınki. */
    public static function guarantee(int $year): array
    {
        $year = max(min($year, array_key_last(self::GUARANTEE)), array_key_first(self::GUARANTEE));

        return ['year' => $year, 'limit' => self::GUARANTEE[$year] * 100];
    }
}
