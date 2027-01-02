<?php

namespace App\Domain\Money;

/** Dilimli tarife (Gelir Vergisi Kanunu m. 103): dilimin üst sınırı, TL => yüzde; 0 son dilimdir. Tutarlar kuruştur. */
final class TaxBrackets
{
    /**
     * Her dilim kendi oranıyla; yarım kuruş yukarı yuvarlanır.
     *
     * @param  array<int, int>  $brackets
     */
    public static function tax(array $brackets, int $base): int
    {
        $hundredths = 0;
        $from = 0;
        foreach ($brackets as $to => $percent) {
            $part = ($to === 0 ? $base : min($base, $to * 100)) - $from;
            if ($part <= 0) {
                break;
            }
            $hundredths += $part * $percent;
            $from += $part;
        }

        return IntegerMath::mulDiv($hundredths, 1, 100);
    }

    /**
     * Matrahın ulaştığı dilimin yüzdesi.
     *
     * @param  array<int, int>  $brackets
     */
    public static function rate(array $brackets, int $base): int
    {
        foreach ($brackets as $to => $percent) {
            if ($to === 0 || $base <= $to * 100) {
                return $percent;
            }
        }

        return 0;
    }
}
