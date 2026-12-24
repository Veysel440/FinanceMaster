<?php

namespace App\Domain\Money;

use InvalidArgumentException;

/**
 * Bir tutarı oranlara göre kuruş kaybetmeden dağıtır (ADR 0072).
 *
 * En büyük kalan yöntemi: herkes aşağı yuvarlanmış payını alır, artan
 * kuruşlar kalanı en büyük olanlara birer birer verilir. Eşitlikte küçük sıra
 * öncedir; aynı girdi her zaman aynı sonucu verir.
 */
final class MoneyAllocator
{
    /**
     * @param  non-empty-list<int>  $ratios
     * @return non-empty-list<Money>
     */
    public static function allocate(Money $total, array $ratios): array
    {
        return array_map(fn (int $minor) => Money::ofMinor($minor, $total->currency), self::split($total->minor, $ratios));
    }

    /**
     * Payların toplamı her zaman $total'dır. Oranı sıfır olan pay sıfırdır;
     * eksi tutarın dağılımı, artı olanın ters işaretlisidir.
     *
     * @param  non-empty-list<int>  $ratios
     * @return non-empty-list<int>
     */
    public static function split(int $total, array $ratios): array
    {
        $sum = array_sum($ratios);
        if ($sum === 0 || min($ratios) < 0) {
            throw new InvalidArgumentException('Oranlar eksi olamaz, en az biri sıfırdan büyük olmalı.');
        }

        $parts = [];
        $rest = [];
        foreach ($ratios as $ratio) {
            [$parts[], $rest[]] = IntegerMath::divMod(abs($total), $ratio, $sum);
        }
        $missing = abs($total) - array_sum($parts);
        arsort($rest); // Kararlı sıralama: eşit kalanlarda küçük sıra önce.
        foreach (array_slice(array_keys($rest), 0, $missing) as $i) {
            $parts[$i]++;
        }

        return $total < 0 ? array_map(fn (int $part) => -$part, $parts) : $parts;
    }
}
