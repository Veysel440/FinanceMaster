<?php

namespace App\Http\Support;

/**
 * Formda yazılan tutarı doğrulamanın beklediği biçime çevirir ("1234.56").
 *
 * Kullanıcı "1.234,56" (Türkçe), "1,234.56" (İngilizce), "1234,5", "₺ 250"
 * yazabilir. Kural dilden bağımsızdır:
 *
 * - Son ayraçtan (nokta ya da virgül) sonra 1–2 basamak varsa o ayraç ondalıktır.
 * - Tam 3 basamak varsa binlik ayracıdır ("1.234" ve "1,234" = 1234); tutarlar
 *   zaten en fazla iki ondalık alır, üç ondalıklı okuma hiçbir zaman geçerli olmaz.
 * - Diğer ayraçlar binliktir ve grupları tam üç basamak olmalıdır.
 *
 * Çözülemeyen girdi olduğu gibi döner; doğrulama kuralı onu reddeder. Kayan
 * noktaya hiç girilmez: işlem tamamen metin üzerindedir.
 */
final class AmountInput
{
    public static function normalize(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        // Boşluklar (bölünmez olanlar dahil) ve para birimi işaretleri.
        $clean = (string) preg_replace('/[\s\x{00A0}\x{202F}]+|₺|\$|€|\b(?:TL|TRY|USD|EUR)\b/iu', '', $value);
        $clean = str_replace("\u{2212}", '-', $clean);
        if ($clean === '') {
            return $value === '' ? $value : '';
        }

        if (preg_match('/^([+-]?)([0-9.,]+)$/', $clean, $m) !== 1) {
            return $value;
        }
        [$sign, $body] = [$m[1] === '-' ? '-' : '', $m[2]];

        $last = max((int) strrpos($body, '.'), (int) strrpos($body, ','));
        $hasSeparator = str_contains($body, '.') || str_contains($body, ',');
        if (! $hasSeparator) {
            return $sign.$body;
        }

        $tail = substr($body, $last + 1);
        $head = substr($body, 0, $last);
        if (strlen($tail) === 3) {
            // Binlik: bütün sayı gruplardan oluşur.
            return self::grouped($body) ?? $value;
        }
        if (strlen($tail) > 2 || preg_match('/[.,]/', $tail) === 1) {
            return $value;
        }

        $integer = $head === '' ? '0' : self::grouped($head);
        if ($integer === null) {
            return $value;
        }

        return $sign.$integer.($tail === '' ? '' : '.'.$tail);
    }

    /** "1.234.567" → "1234567"; gruplar tutarsızsa null. Tek tür ayraç kabul edilir. */
    private static function grouped(string $part): ?string
    {
        if (! str_contains($part, '.') && ! str_contains($part, ',')) {
            return $part;
        }
        $separator = str_contains($part, '.') ? '.' : ',';
        if (str_contains($part, $separator === '.' ? ',' : '.')) {
            return null;
        }
        $groups = explode($separator, $part);
        $first = array_shift($groups);
        if ($first === '' || strlen($first) > 3) {
            return null;
        }
        foreach ($groups as $group) {
            if (strlen($group) !== 3) {
                return null;
            }
        }

        return $first.implode('', $groups);
    }
}
