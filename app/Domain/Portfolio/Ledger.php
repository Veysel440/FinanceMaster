<?php

namespace App\Domain\Portfolio;

use App\Domain\Money\IntegerMath;

/**
 * Tek varlığın defteri: ağırlıklı ortalama maliyet (ADR 0040). Kayıtlar gün
 * sırasıyla, aynı günün alışları satışlarından önce işlenir.
 *
 * Alış masrafı maliyete eklenir, satış masrafı gelirden düşer. Satılan payın
 * maliyeti miktarıyla orantılıdır; hepsi satılınca maliyet tam olarak sıfırlanır.
 * Her an: maliyet = yatırılan net para + satışlardan kâr.
 */
final class Ledger
{
    public int $quantity = 0;

    /** Eldekinin maliyeti, kuruş. */
    public int $cost = 0;

    /** Satışlardan kâr (zarar eksi), kuruş. */
    public int $realised = 0;

    /** @return int Bu kaydın getirdiği kâr; alışta sıfır. */
    public function apply(Trade $trade): int
    {
        if (! $trade->sell) {
            $this->quantity += $trade->quantity;
            $this->cost -= $trade->cash();

            return 0;
        }
        if ($trade->quantity > $this->quantity) {
            throw new Oversold($trade, $this->quantity);
        }

        $sold = IntegerMath::mulDiv($this->cost, $trade->quantity, $this->quantity);
        $gain = $trade->cash() - $sold;
        $this->quantity -= $trade->quantity;
        $this->cost -= $sold;
        $this->realised += $gain;

        return $gain;
    }

    /** Cepten çıkan net para: alışlar − satışlar, kuruş. */
    public function invested(): int
    {
        return $this->cost - $this->realised;
    }
}
