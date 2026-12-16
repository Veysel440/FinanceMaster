<?php

namespace App\View;

use App\Domain\Market\MarketSymbol;
use App\Services\Market\StoredRate;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

/** Kurların ekrandaki metni. Tam sayı aritmetiği; gizlilik modu piyasa fiyatını gizlemez. */
final class MarketRateText
{
    /** TL'nin on binde biri → "₺51,32"; 1 TL'nin altında dört basamak: "₺0,0338". */
    public static function price(int $scaled, string $locale): string
    {
        if ($scaled < 10_000) {
            return MoneyFormatter::format(intdiv($scaled, 100), 'TRY', $locale).str_pad((string) ($scaled % 100), 2, '0', STR_PAD_LEFT);
        }

        return MoneyFormatter::format(intdiv($scaled + 50, 100), 'TRY', $locale);
    }

    /** Yüzdenin yüzde biri → "%1,54" / "1.54%"; yönü ok ve ekran okuyucu metni taşır. */
    public static function change(int $points, string $locale): string
    {
        $value = intdiv(abs($points), 100).($locale === 'tr' ? ',' : '.').str_pad((string) (abs($points) % 100), 2, '0', STR_PAD_LEFT);

        return $locale === 'tr' ? '%'.$value : $value.'%';
    }

    /** Bugünse yalnızca saat, değilse gün ve saat (iş saat diliminde). */
    public static function time(CarbonImmutable $at, string $locale): string
    {
        $local = $at->setTimezone(BusinessDate::timezone())->locale($locale);

        return $local->translatedFormat($local->isSameDay(CarbonImmutable::now(BusinessDate::timezone())) ? 'H:i' : 'j M H:i');
    }

    /**
     * Kurlar sayfasının bölümleri, boş olan yok.
     *
     * @param  list<StoredRate>  $rates
     * @return array<string, list<StoredRate>>
     */
    public static function groups(array $rates): array
    {
        $groups = [];
        foreach ($rates as $rate) {
            $groups[MarketSymbol::from($rate->symbol)->isCurrency() ? 'currencies' : 'metals'][] = $rate;
        }

        return $groups;
    }

    /**
     * Kaynak başına en son fiyat saati.
     *
     * @param  list<StoredRate>  $rates
     * @return array<string, CarbonImmutable>
     */
    public static function sources(array $rates): array
    {
        $sources = [];
        foreach ($rates as $rate) {
            $known = $sources[$rate->source] ?? null;
            if ($known === null || $rate->quotedAt->greaterThan($known)) {
                $sources[$rate->source] = $rate->quotedAt;
            }
        }

        return $sources;
    }

    /** @param  list<StoredRate>  $rates */
    public static function isStale(array $rates): bool
    {
        return self::olderThan($rates, (int) config('market.stale_minutes'));
    }

    /**
     * Zamanlayıcı gecikmiş: açık sayfa dakikayı beklemeden yeniler.
     *
     * @param  list<StoredRate>  $rates
     */
    public static function isOverdue(array $rates): bool
    {
        return $rates === [] || self::olderThan($rates, (int) config('market.overdue_minutes'));
    }

    /** @param  list<StoredRate>  $rates */
    private static function olderThan(array $rates, int $minutes): bool
    {
        $limit = CarbonImmutable::now()->subMinutes($minutes);
        foreach ($rates as $rate) {
            if ($rate->fetchedAt->lessThan($limit)) {
                return true;
            }
        }

        return false;
    }
}
