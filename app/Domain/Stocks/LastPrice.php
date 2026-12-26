<?php

namespace App\Domain\Stocks;

use App\Domain\Money\IntegerMath;
use App\Domain\Portfolio\Trade;

/**
 * Hissenin son bilinen fiyatı. Kaynağı yalnızca alış, satış ve yazılan fiyattır;
 * hakkın kullanım ve satış fiyatı hissenin fiyatı değildir.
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
            $this->fine = self::split($this->fine, $entry);
        } elseif (in_array($entry->kind, [StockEntry::BUY, StockEntry::SELL, StockEntry::PRICE], true)) {
            [$this->day, $this->fine] = [$entry->day, $entry->price * 1000];
        }
    }

    /** TL'nin on binde biri. */
    public function price(): int
    {
        return intdiv($this->fine + 500, 1000);
    }

    /**
     * Önce birleştirme, sonra bedelsiz ve bedelli birlikte. Bedelsizden sonraki fiyat
     * kullanım fiyatını aşmıyorsa hakkın değeri yoktur, bedelli fiyatı değiştirmez.
     */
    public static function split(int $price, StockEntry $split): int
    {
        if ($split->merge !== null) {
            $price = min(self::MAX, IntegerMath::mulDiv($price, StockBook::RATIO, $split->merge));
        }
        $shares = StockBook::RATIO + ($split->bonus ?? 0);
        $plain = IntegerMath::mulDiv($price, StockBook::RATIO, $shares);
        $use = $split->price * 1000;
        if ($split->rights === null || $plain <= $use) {
            return $plain;
        }

        return IntegerMath::mulDiv($price + IntegerMath::mulDiv($split->rights, $use, StockBook::RATIO), StockBook::RATIO, $shares + $split->rights);
    }
}
