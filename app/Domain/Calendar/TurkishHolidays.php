<?php

namespace App\Domain\Calendar;

use Carbon\CarbonImmutable;

/**
 * Türkiye'nin tam gün resmî tatilleri (2429 sayılı Kanun). Sabit tablodur:
 * dinî bayramlar hesaplanmaz, Diyanet İşleri Başkanlığı'nın yayımladığı
 * tarihler yazılır (vakithesaplama.diyanet.gov.tr, "Dini Günler").
 *
 * Yarım günler (arifeler, 28 Ekim) ve idari izinle uzatılan günler tatil sayılmaz.
 */
final class TurkishHolidays
{
    /** Tablonun sürümü; tarih eklenince ya da düzeltilince değişir. */
    public const VERSION = '2026-12-24';

    /** Dinî bayramların bilindiği yıllar. Dışında yalnızca ulusal günler ve hafta sonu bilinir. */
    public const RELIGIOUS_FROM = 2024;

    public const RELIGIOUS_UNTIL = 2030;

    /** "ay-gün". */
    public const NATIONAL = ['01-01', '04-23', '05-01', '05-19', '07-15', '08-30', '10-29'];

    /** Bayramların 1. günü: Ramazan Bayramı 3, Kurban Bayramı 4 gündür. */
    public const RAMADAN = ['2024-04-10', '2025-03-30', '2026-03-20', '2027-03-09', '2028-02-26', '2029-02-14', '2030-02-04'];

    public const SACRIFICE = ['2024-06-16', '2025-06-06', '2026-05-27', '2027-05-16', '2028-05-05', '2029-04-24', '2030-04-13'];

    /**
     * Tablo bir yıl sonrasını kapsamıyorsa uyarı: kartların ve taksitlerin son
     * ödeme günleri bir yıl ileriye kadar hesaplanır.
     */
    public static function warning(CarbonImmutable $today): ?string
    {
        return $today->year + 1 > self::RELIGIOUS_UNTIL
            ? 'Dinî bayram takvimi '.self::RELIGIOUS_UNTIL.' sonunda bitiyor; yeni tarihleri TurkishHolidays tablosuna ekleyin.'
            : null;
    }
}
