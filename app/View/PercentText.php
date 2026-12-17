<?php

namespace App\View;

/**
 * Yüzdeyi dilin yazımıyla verir. Türkçede iyelik eki sayının okunuşuna göre
 * değişir: "%25'i", "%40'ı", "%100'ü". Ek son okunan basamaktan seçilir
 * (birler, yoksa onlar, yoksa yüz/bin).
 */
final class PercentText
{
    private const ONES = ['ı', 'i', 'si', 'ü', 'ü', 'i', 'sı', 'si', 'i', 'u'];

    private const TENS = ['', 'u', 'si', 'u', 'ı', 'si', 'ı', 'i', 'i', 'ı'];

    /** On binde bir birimindeki oran: 425 → "%4,25" / "4.25%". */
    public static function basisPoints(int $points, ?string $locale = null): string
    {
        $value = MoneyInput::value($points, $locale);

        return ($locale ?? app()->getLocale()) === 'tr' ? '%'.$value : $value.'%';
    }

    public static function possessive(int $percent, ?string $locale = null): string
    {
        $v = abs($percent);
        if (($locale ?? app()->getLocale()) !== 'tr') {
            return $v.'%';
        }

        $suffix = match (true) {
            $v === 0 => self::ONES[0],
            $v % 10 !== 0 => self::ONES[$v % 10],
            $v % 100 !== 0 => self::TENS[intdiv($v, 10) % 10],
            $v % 1000 !== 0 => 'ü',
            default => 'i',
        };

        return '%'.$v."'".$suffix;
    }
}
