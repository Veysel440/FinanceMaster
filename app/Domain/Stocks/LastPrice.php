<?php

namespace App\Domain\Stocks;

use App\Domain\Money\IntegerMath;
use App\Domain\Portfolio\Trade;

/**
 * Hissenin son bilinen fiyatı. Kaynağı yalnızca alış, satış ve yazılan fiyattır.
 * Fiyattan sonraki her bölünme fiyatı da böler: yeni fiyat yazılana kadar adet
 * artarken değer aynı kalır.
 */
final class LastPrice
{
    /** Bir TL'nin iç ölçeği: bölünmenin yuvarlaması büyük adette lirayı bulmasın. */
    public const FINE = Trade::UNIT * 1000;

    /** Bölünmeyle düzeltilmiş fiyat en çok 10 milyon TL; daha büyüğü burada durur ki sayı taşmasın. */
    public const MAX = 10_000_000 * self::FINE;

    /** Son fiyatın yazıldığı gün; hiç yoksa boş. */
    public string $day = '';

    /** İç ölçekte. */
    public int $fine = 0;

    public function apply(StockEntry $entry): void
    {
        if ($entry->kind === StockEntry::SPLIT) {
            $this->fine = self::split($this->fine, $entry->merge, $entry->bonus);
        } elseif ($entry->kind !== StockEntry::OPENING) {
            [$this->day, $this->fine] = [$entry->day, $entry->price * 1000];
        }
    }

    /** TL'nin on binde biri. */
    public function price(): int
    {
        return intdiv($this->fine + 500, 1000);
    }

    /** Önce birleştirme, sonra bedelsiz. */
    public static function split(int $price, ?int $merge, ?int $bonus): int
    {
        if ($merge !== null) {
            $price = min(self::MAX, IntegerMath::mulDiv($price, StockBook::RATIO, $merge));
        }

        return $bonus === null ? $price : IntegerMath::mulDiv($price, StockBook::RATIO, StockBook::RATIO + $bonus);
    }
}
