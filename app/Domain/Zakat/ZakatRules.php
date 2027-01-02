<?php

namespace App\Domain\Zakat;

use App\Domain\Money\IntegerMath;
use App\Domain\Portfolio\Trade;
use Carbon\CarbonImmutable;

/** Zekât kuralları (ADR 0102); Diyanet İşleri Başkanlığı, "Zekât Sıkça Sorulanlar". */
final class ZakatRules
{
    /** Nisap: 80,18 gram 24 ayar altın, gramın on binde biriyle. */
    public const NISAB = 801_800;

    /** Kırkta bir. */
    private const SHARE = 40;

    /** Nisabın TL karşılığı; $price gram altının alış fiyatıdır. */
    public static function nisab(int $price): int
    {
        return Trade::worth(self::NISAB, $price);
    }

    public static function amount(int $net): int
    {
        return IntegerMath::mulDiv($net, 1, self::SHARE);
    }

    /**
     * Başlangıçtan $year kamerî yıl sonrası. 30 kamerî yıl 10.631 gündür; yıl 354 ya da 355 gün çeker.
     * Hilalin görüldüğü güne göre bir gün oynayabilir; aşağı yuvarlandığı için gecikmez.
     */
    public static function dueOn(CarbonImmutable $started, int $year): CarbonImmutable
    {
        return $started->addDays(intdiv($year * 10_631, 30));
    }

    /** Başlangıçtan sonraki, $after gününden de sonraki ilk yıl dönümü. */
    public static function next(CarbonImmutable $started, ?CarbonImmutable $after): CarbonImmutable
    {
        for ($year = 1; $after !== null && self::dueOn($started, $year)->lte($after); $year++);

        return self::dueOn($started, $year);
    }
}
