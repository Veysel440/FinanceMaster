<?php

namespace App\Http\Support;

/**
 * Formda yazılan miktar ve birim fiyatı "1234.5678" biçimine çevirir. Tutardan
 * (AmountInput) farkı: ikiden çok ondalık olabilir, bu yüzden "1,234" dilin
 * ondalık ayracına göre okunur (Türkçede bir tam 234, İngilizcede 1234).
 *
 * Çözülemeyen girdi olduğu gibi döner; doğrulama reddeder. İşlem metin üzerindedir.
 */
final class DecimalInput
{
    public static function normalize(mixed $value, string $locale): mixed
    {
        if (! is_string($value)) {
            return $value;
        }
        $clean = (string) preg_replace(['/[\s\x{00A0}\x{202F}₺]+/u', '/(?:TL|TRY|gram|gr|g|adet)$/iu'], '', $value);
        if (preg_match('/^[0-9.,]*$/D', $clean) !== 1) {
            return $value;
        }

        $dots = substr_count($clean, '.');
        $commas = substr_count($clean, ',');
        if ($dots + $commas === 0) {
            return $clean;
        }

        if ($dots > 0 && $commas > 0) {
            $point = strrpos($clean, '.') > strrpos($clean, ',') ? '.' : ',';
        } elseif ($dots + $commas > 1) {
            $point = $dots > 0 ? ',' : '.'; // Yinelenen ayraç binliktir.
        } else {
            $used = $dots > 0 ? '.' : ',';
            $thousands = $used === ($locale === 'tr' ? '.' : ',') && preg_match('/^[1-9]\d{0,2}[.,]\d{3}$/D', $clean) === 1;
            $point = $thousands ? ($used === '.' ? ',' : '.') : $used;
        }

        [$whole, $fraction] = [...explode($point, $clean, 2), ''];
        $group = $point === '.' ? ',' : '.';
        if (strpbrk($fraction, '.,') !== false || (str_contains($whole, $group) && preg_match('/^\d{1,3}(?:[.,]\d{3})+$/D', $whole) !== 1)) {
            return $value;
        }
        $whole = str_replace($group, '', $whole);

        return $whole === '' && $fraction === '' ? $value : ($whole === '' ? '0' : $whole).($fraction === '' ? '' : '.'.$fraction);
    }
}
