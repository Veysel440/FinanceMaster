<?php

namespace App\View;

/**
 * Düzenleme formuna yazılacak tutar: gruplamasız, dilin ondalık ayracıyla
 * ("1250,00" / "1250.00"). AmountInput bunu geri okur. Tam sayı aritmetiği.
 */
final class MoneyInput
{
    public static function value(int $minor, ?string $locale = null): string
    {
        $separator = ($locale ?? app()->getLocale()) === 'tr' ? ',' : '.';
        $sign = $minor < 0 ? '-' : '';
        // PHP_INT_MIN'in mutlak değeri int'e sığmaz; kuruş ve tam kısım ayrı alınır.
        $units = abs(intdiv($minor, 100));
        $cents = abs($minor % 100);

        return $sign.$units.$separator.str_pad((string) $cents, 2, '0', STR_PAD_LEFT);
    }
}
