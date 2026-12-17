<?php

namespace App\Domain\Portfolio;

use App\Domain\Money\IntegerMath;

/** Bir alış ya da satış. Miktar birimin, fiyat TL'nin on binde biridir; masraf kuruştur. */
final readonly class Trade
{
    /** Miktar ve fiyatın ölçeği. */
    public const UNIT = 10_000;

    public function __construct(
        public int $id,
        public bool $sell,
        public string $day,
        public int $quantity,
        public int $price,
        public int $fee,
    ) {}

    /** Miktar × fiyat, kuruş. */
    public function gross(): int
    {
        return self::worth($this->quantity, $this->price);
    }

    /** Cebe etkisi, kuruş: alışta masrafla birlikte eksi, satışta masraf düşülmüş artı. */
    public function cash(): int
    {
        return $this->sell ? $this->gross() - $this->fee : -$this->gross() - $this->fee;
    }

    public static function worth(int $quantity, int $price): int
    {
        return IntegerMath::mulDiv($quantity, $price, intdiv(self::UNIT * self::UNIT, 100));
    }
}
