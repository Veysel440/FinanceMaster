<?php

namespace App\Domain\Card;

/**
 * Bireysel TL kredi kartı kuralları (ADR 0084). Tutarlar kuruş, oranlar on binde birdir (358 = %3,58).
 *
 * Kaynaklar değişince yalnızca burası güncellenir:
 * - Asgari ödeme: BDDK kararı 11605 (19.11.2026).
 * - Azami aylık akdi faiz: TCMB, 1 Ocak 2027'den itibaren.
 * - Vergi: faizin %15'i KKDF, %15'i BSMV.
 */
final class CardRules
{
    /** Faize eklenen KKDF ve BSMV. */
    public const TAX_PERCENT = 30;

    /** Elle yazılabilen en yüksek aylık oran: %10. Asgari ödeme bu oranda da borcu azaltır. */
    public const MAX_RATE = 1_000;

    /** Kalan çok küçülünce asgari ödeme borcu bitirsin: 100 TL'nin altına inmez (varsayım). */
    private const MIN_PAYMENT = 100_00;

    /** Aylık en yüksek akdi faiz; dönem borcunun tamamına tek oran uygulanır. */
    public static function maxRate(int $statement): int
    {
        return match (true) {
            $statement < 40_000_00 => 308,
            $statement <= 200_000_00 => 358,
            default => 408,
        };
    }

    public static function minimumPayment(int $statement, int $limit): int
    {
        $percent = match (true) {
            $limit <= 100_000_00 => 20,
            $limit <= 200_000_00 => 30,
            default => 40,
        };

        return min($statement, max(self::MIN_PAYMENT, intdiv($statement * $percent + 99, 100)));
    }

    /** Bir aylık faiz, vergisiyle; en yakın kuruşa. */
    public static function interest(int $debt, int $rate): int
    {
        return intdiv($debt * $rate * (100 + self::TAX_PERCENT) + 500_000, 1_000_000);
    }
}
