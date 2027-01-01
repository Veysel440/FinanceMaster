<?php

namespace App\Domain\Rent;

use App\Domain\Money\IntegerMath;

/**
 * Konut kira gelirinin vergisi, götürü ya da gerçek giderle (ADR 0091, 0092; Gelir Vergisi Kanunu m. 21, 74, 103).
 * Tutarlar kuruştur; tam sayıyla hesaplanır, yarım kuruş yukarı yuvarlanır.
 *
 * @phpstan-type Estimate array{exemption: int, rest: int, expense: int, base: int, tax: int, first: int, second: int, stamp: int|null}
 */
final class RentTax
{
    public const FIRST_YEAR = 2026;

    /** İstisnadan sonra kalanın yüzdesi. */
    public const LUMP_PERCENT = 15;

    /**
     * Gelirin elde edildiği yıla göre, TL. Kaynak: Gelir Vergisi Genel Tebliği Seri No 332 ve 337.
     * limit: brüt gelirlerin toplamı bunu aşarsa istisna yoktur (103. maddenin ücretteki üçüncü dilimi).
     * stamp: beyanın verildiği, yani sonraki yılın damga vergisi, kuruş (Damga Vergisi Genel Tebliği Seri No 72); henüz açıklanmadıysa null.
     * brackets: ücret dışı tarife; dilimin üst sınırı => yüzde, 0 son dilimdir.
     */
    private const YEARS = [
        2026 => ['exemption' => 58_000, 'limit' => 1_500_000, 'stamp' => 152_050, 'brackets' => [190_000 => 15, 400_000 => 20, 1_000_000 => 27, 5_300_000 => 35, 0 => 40]],
        2027 => ['exemption' => 74_000, 'limit' => 1_900_000, 'stamp' => null, 'brackets' => [240_000 => 15, 500_000 => 20, 1_270_000 => 27, 6_700_000 => 35, 0 => 40]],
    ];

    /** Yılın tutarları girilmemişse vergi hesaplanmaz. */
    public static function knows(int $year): bool
    {
        return isset(self::YEARS[$year]);
    }

    /** @return list<int> Tutarları bilinen yıllar. */
    public static function years(): array
    {
        return array_keys(self::YEARS);
    }

    /** Tarifenin ikinci diliminin üst sınırı, kuruş: GVK 86/1-c'deki beyan sınırı (temettü, ADR 0098). */
    public static function secondBracket(int $year): int
    {
        return array_keys(self::YEARS[$year]['brackets'])[1] * 100;
    }

    public static function exemption(int $year): int
    {
        return self::YEARS[$year]['exemption'] * 100;
    }

    public static function limit(int $year): int
    {
        return self::YEARS[$year]['limit'] * 100;
    }

    /**
     * @param  int  $gross  Yılın kira geliri, kuruş.
     * @param  int|null  $actual  Gerçek giderlerin toplamı; null ise götürü gider uygulanır.
     * @return Estimate
     */
    public static function estimate(int $year, int $gross, bool $exempt, ?int $actual = null): array
    {
        $exemption = $exempt ? min($gross, self::exemption($year)) : 0;
        $rest = $gross - $exemption;
        // Gerçek giderin istisnaya düşen kısmı indirilemez: gider × vergiye tabi kira ÷ toplam kira.
        $expense = $actual === null || $gross === 0
            ? IntegerMath::mulDiv($rest, self::LUMP_PERCENT, 100)
            : IntegerMath::mulDiv(min($actual, $gross), $rest, $gross);
        $tax = self::tax($year, $rest - $expense);

        return [
            'exemption' => $exemption, 'rest' => $rest, 'expense' => $expense, 'base' => $rest - $expense,
            'tax' => $tax, 'first' => $tax - intdiv($tax, 2), 'second' => intdiv($tax, 2),
            'stamp' => self::YEARS[$year]['stamp'],
        ];
    }

    /** Matrahın vergisi: her dilim kendi oranıyla. */
    public static function tax(int $year, int $base): int
    {
        $hundredths = 0;
        $from = 0;
        foreach (self::YEARS[$year]['brackets'] as $to => $percent) {
            $part = ($to === 0 ? $base : min($base, $to * 100)) - $from;
            if ($part <= 0) {
                break;
            }
            $hundredths += $part * $percent;
            $from += $part;
        }

        return IntegerMath::mulDiv($hundredths, 1, 100);
    }
}
