<?php

namespace App\Domain\Market;

/**
 * Ondalık metni ölçekli tam sayıya çevirir ("51.3161", 4 → 513161). Kayan
 * noktalı aritmetik yapılmaz; fazla basamak yarım yukarı yuvarlanır. JSON'dan
 * gelen sayı önce en kısa metnine döner (51.3161 → "51.3161").
 */
final class DecimalText
{
    public static function toScaled(mixed $value, int $scale): ?int
    {
        $text = is_int($value) || is_float($value) ? json_encode($value) : $value;
        if (! is_string($text) || preg_match('/^(-?)(\d{1,9})(?:\.(\d{1,20}))?$/D', trim($text), $m) !== 1) {
            return null;
        }
        $fraction = str_pad($m[3] ?? '', $scale + 1, '0');
        $scaled = (int) ($m[2].substr($fraction, 0, $scale)) + ((int) $fraction[$scale] >= 5 ? 1 : 0);

        return $m[1] === '-' ? -$scaled : $scaled;
    }

    /** Tersi: 513161, 4 → "51.3161". */
    public static function fromScaled(int $value, int $scale): string
    {
        return bcdiv((string) $value, bcpow('10', (string) $scale), $scale);
    }
}
