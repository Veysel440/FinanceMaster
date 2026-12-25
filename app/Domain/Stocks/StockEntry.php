<?php

namespace App\Domain\Stocks;

use App\Domain\Portfolio\Trade;

/**
 * Bir hissenin defterindeki tek satır. Türün değeri, aynı gün içindeki sırasıdır:
 * bölünme, açılış, alış, (hak kullanımı, hak satışı), satış, yazılan fiyat.
 */
final readonly class StockEntry
{
    public const SPLIT = 0;

    public const OPENING = 1;

    public const BUY = 2;

    public const SELL = 5;

    public const PRICE = 6;

    /** @param  self::*  $kind */
    public function __construct(
        public int $kind,
        public string $day,
        public int $id = 0,
        /** Lotun on binde biri. */
        public int $quantity = 0,
        /** TL'nin on binde biri. Açılışta o gün yazılan fiyattır, bilinmiyorsa sıfır. */
        public int $price = 0,
        /** Kuruş: açılışta toplam maliyet, alış ve satışta masraf. */
        public int $minor = 0,
        /** Birleştirmede kalan pay, on milyonda bir. */
        public ?int $merge = null,
        /** Bedelsizde lot başına yeni lot, on milyonda bir. */
        public ?int $bonus = null,
    ) {}

    /** Alış ya da satışın para hesabı, altın ve dövizinkiyle aynıdır. */
    public function trade(): Trade
    {
        return new Trade($this->id, $this->kind === self::SELL, $this->day, $this->quantity, $this->price, $this->minor);
    }

    /** Hesaba etkisi, kuruş: alışta eksi, satışta artı; diğerlerinde sıfır. */
    public function cash(): int
    {
        return in_array($this->kind, [self::BUY, self::SELL], true) ? $this->trade()->cash() : 0;
    }

    /** @return array{string, int, int} Defter sırası. */
    public function order(): array
    {
        return [$this->day, $this->kind, $this->id];
    }
}
