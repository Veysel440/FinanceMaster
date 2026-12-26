<?php

namespace App\Domain\Stocks;

use App\Domain\Portfolio\Trade;

/**
 * Bir hissenin defterindeki tek satır. Türün değeri, aynı gün içindeki sırasıdır:
 * bölünme, açılış, alış, hak kullanımı, hak satışı, satış, yazılan fiyat.
 */
final readonly class StockEntry
{
    public const SPLIT = 0;

    public const OPENING = 1;

    public const BUY = 2;

    /** Bedelli hakkıyla, kullanım fiyatından alış. */
    public const RIGHTS_BUY = 3;

    /** Hakkın kendisini satış. */
    public const RIGHTS_SELL = 4;

    public const SELL = 5;

    public const PRICE = 6;

    /** @param  self::*  $kind */
    public function __construct(
        public int $kind,
        public string $day,
        public int $id = 0,
        /** Lotun on binde biri. */
        public int $quantity = 0,
        /** TL'nin on binde biri. Açılışta o gün yazılan fiyattır, bilinmiyorsa sıfır; bölünmede hakkın kullanım fiyatı. */
        public int $price = 0,
        /** Kuruş: açılışta toplam maliyet, diğer işlemlerde masraf. */
        public int $minor = 0,
        /** Birleştirmede kalan pay, on milyonda bir. */
        public ?int $merge = null,
        /** Bedelsizde lot başına yeni lot, on milyonda bir. */
        public ?int $bonus = null,
        /** Bedellide lot başına hak, on milyonda bir. */
        public ?int $rights = null,
        /** Hakkın son günü, o gün dâhil. */
        public string $until = '',
    ) {}

    /** Alış ya da satışın para hesabı, altın ve dövizinkiyle aynıdır. */
    public function trade(): Trade
    {
        return new Trade($this->id, in_array($this->kind, [self::SELL, self::RIGHTS_SELL], true), $this->day, $this->quantity, $this->price, $this->minor);
    }

    /** Hesaba etkisi, kuruş: alışta eksi, satışta artı; diğerlerinde sıfır. */
    public function cash(): int
    {
        return $this->kind >= self::BUY && $this->kind <= self::SELL ? $this->trade()->cash() : 0;
    }

    /** @return array{string, int, int} Defter sırası. */
    public function order(): array
    {
        return [$this->day, $this->kind, $this->id];
    }
}
