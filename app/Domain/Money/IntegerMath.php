<?php

namespace App\Domain\Money;

use InvalidArgumentException;

/** Kayan noktasız çarpma ve bölme. */
final class IntegerMath
{
    /**
     * a × b ÷ c, yarım yukarı yuvarlanmış. Çarpım 64 bite sığmasa da sonuç
     * tamdır: bölümün kalanı, b'nin basamaklarıyla elde bölme gibi yürütülür.
     * c, PHP_INT_MAX'in yirmide birinden küçük olmalıdır.
     */
    public static function mulDiv(int $a, int $b, int $c): int
    {
        if ($a < 0 || $b < 0 || $c <= 0) {
            throw new InvalidArgumentException('mulDiv negatif sayı ve sıfıra bölme kabul etmez.');
        }

        $rest = $a % $c;
        $carry = 0;
        $quotient = 0;
        foreach (str_split((string) $b) as $digit) {
            $carry = $carry * 10 + $rest * (int) $digit;
            $quotient = $quotient * 10 + intdiv($carry, $c);
            $carry %= $c;
        }

        return intdiv($a, $c) * $b + $quotient + ($carry * 2 >= $c ? 1 : 0);
    }
}
