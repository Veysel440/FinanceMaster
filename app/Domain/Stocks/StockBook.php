<?php

namespace App\Domain\Stocks;

use App\Domain\Money\IntegerMath;
use App\Domain\Portfolio\Ledger;
use App\Domain\Portfolio\Trade;

/**
 * Tek hissenin defteri (ADR 0078): ağırlıklı ortalama maliyet, bölünmeler ve son
 * fiyat. Satırlar StockEntry::order sırasıyla verilir.
 *
 * Bölünme maliyeti değiştirmez, adedi orandan yeniden hesaplar; bu yüzden geçmişe
 * eklenen bir alış da doğru bölünür.
 */
final class StockBook
{
    /** Oranların ölçeği. KAP oranları yüzdenin beş ondalığıyla yazar: tam karşılığı. */
    public const RATIO = 10_000_000;

    /** En çok 100 milyon lot. */
    public const MAX_QUANTITY = 100_000_000 * Trade::UNIT;

    /** Bir hissenin değeri en çok 100 milyar TL, kuruş. Toplamlar 64 bite rahat sığar. */
    public const MAX_VALUE = 10_000_000_000_000;

    public readonly Ledger $ledger;

    public readonly LastPrice $price;

    /** Açılış günlerindeki değer eksi yazılan maliyet, kuruş: takipten önce oluşan kâr. */
    public int $carried = 0;

    public function __construct()
    {
        $this->ledger = new Ledger;
        $this->price = new LastPrice;
    }

    /**
     * Kayıttan önce bütün defter denetlenir. Değer ve fiyat sınırı yalnızca buradadır: okuma, aradaki
     * yazılmış fiyatları atladığı için geçerli bir defterde de anlık olarak sınırı aşabilir.
     *
     * @param  list<StockEntry>  $entries  Defter sırasıyla, yazılmış fiyatların hepsiyle.
     */
    public static function validate(array $entries): void
    {
        $book = new self;
        foreach ($entries as $entry) {
            $book->apply($entry);
            if ($book->price->fine >= LastPrice::MAX || $book->value() > self::MAX_VALUE) {
                throw new StockLimit;
            }
        }
    }

    /** @return int Bu satırın getirdiği kâr; satış dışında sıfır. */
    public function apply(StockEntry $entry): int
    {
        $gain = 0;
        switch ($entry->kind) {
            case StockEntry::SPLIT:
                $this->split($entry->merge, $entry->bonus);
                break;
            case StockEntry::OPENING:
                $this->ledger->quantity += $entry->quantity;
                $this->ledger->cost += $entry->minor;
                $this->carried += $entry->price === 0 ? 0 : Trade::worth($entry->quantity, $entry->price) - $entry->minor;
                break;
            case StockEntry::BUY:
            case StockEntry::SELL:
                $gain = $this->ledger->apply($entry->trade());
                break;
        }
        $this->price->apply($entry);
        if ($this->ledger->quantity > self::MAX_QUANTITY) {
            throw new StockLimit;
        }

        return $gain;
    }

    /** Eldekinin son fiyatla değeri, kuruş. */
    public function value(): int
    {
        return IntegerMath::mulDiv($this->ledger->quantity, $this->price->fine, intdiv(Trade::UNIT * LastPrice::FINE, 100));
    }

    private function split(?int $merge, ?int $bonus): void
    {
        $held = $this->ledger->quantity;
        if ($merge !== null) {
            $held = IntegerMath::mulDiv($held, $merge, self::RATIO);
        }
        if ($bonus !== null) {
            $held += IntegerMath::mulDiv($held, $bonus, self::RATIO);
        }
        // Adet sıfıra yuvarlanırsa maliyet sahipsiz kalırdı.
        if ($held === 0 && $this->ledger->quantity > 0) {
            throw new StockLimit;
        }
        $this->ledger->quantity = $held;
    }
}
