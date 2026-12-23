<?php

namespace App\View;

/**
 * Hazır cümlelerdeki tutarları gizlilik modunda "•••" yapar. Bildirim metni,
 * durum iletisi ve SMS gibi metinlerde tutar cümlenin içindedir; ayrı bir
 * alan olmadığı için eskiden kaydedilmiş satırlar da ancak böyle gizlenir.
 *
 * Kaçırmaktansa fazla gizlenir: ayraçlı her sayı ("1.234,56", "1,234.56",
 * "17,5") ve para birimine değen her sayı ("₺499", "499 TL") tutar sayılır.
 * Tarihler, yüzdeler ve düz sayılar ("3 ödemen") okunur kalır; tasarruf
 * oranı ise raporlardaki gibi gizlenir.
 */
final class PrivateText
{
    private const PATTERN = <<<'REGEX'
        ~
        (?: (?<![\d.,]) \d{1,2} ([./-]) \d{1,2} \1 (?:20)?\d{2} (?!\d)      # 25.12.2026
          | (?<!oranın\x20) % [-+−]? \d{1,3} (?:[.,]\d{1,2})? (?![.,]?\d)   # %45,1
          | (?<![\d.,]) \d{1,3} (?:[.,]\d{1,2})? % (?!\d)                   # 45.1%
        ) (*SKIP)(*FAIL)
        | (?<=oranın\x20%) (?&num)
        | (?&num) (?= \s? (?&cur) )
        | (?: [₺$€£] | \b(?:TRY|TL|USD|EUR|GBP) ) \s? [-+−]? \K (?&num)
        | (?<!\d) \d{1,3} (?:[\s'’]\d{3})+ (?:[.,]\d+)* (?!\d)
        | \d+ (?:[.,]\d+)+
        (?(DEFINE)
            (?<num> \d+ (?:[.,\s'’]\d+)* )
            (?<cur> [₺$€£] | TRY | TL | USD | EUR | GBP | l[iıİ]ra )
        )
        ~xiu
        REGEX;

    public static function format(string $text, bool $masked): string
    {
        // Eşleştirme hata verirse (bozuk UTF-8) metin açık yazılmaz.
        return $masked ? (preg_replace(self::PATTERN, '•••', $text) ?? '•••') : $text;
    }
}
