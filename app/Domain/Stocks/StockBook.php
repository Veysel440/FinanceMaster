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
 * eklenen bir alış da doğru bölünür. Bedellide doğan hak kullanılana, satılana ya da
 * süresi dolana kadar hisseyle birlikte değer sayılır.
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

    /** Son bölünme, bedelliyse. */
    private ?StockEntry $issue = null;

    /** O bedelliden kullanılmamış ve satılmamış hak, lotun on binde biri. */
    private int $rights = 0;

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
            if ($book->price->fine >= LastPrice::MAX || $book->value($entry->day) > self::MAX_VALUE) {
                throw new StockLimit;
            }
        }
    }

    /** @return int Bu satırın getirdiği kâr; satış ve hak satışı dışında sıfır. */
    public function apply(StockEntry $entry): int
    {
        $gain = 0;
        switch ($entry->kind) {
            case StockEntry::SPLIT:
                $this->split($entry);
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
            case StockEntry::RIGHTS_BUY:
                $this->spendRights($entry);
                $this->ledger->apply($entry->trade());
                break;
            case StockEntry::RIGHTS_SELL:
                // Hakkın parası maliyetten düşer; maliyeti aşan kısmı kârdır.
                $this->spendRights($entry);
                $gain = max(0, $entry->cash() - $this->ledger->cost);
                $this->ledger->cost += $gain - $entry->cash();
                $this->ledger->realised += $gain;
                break;
        }
        $this->price->apply($entry);
        if ($this->ledger->quantity > self::MAX_QUANTITY) {
            throw new StockLimit;
        }

        return $gain;
    }

    /** Eldekinin ve süresi dolmamış hakkın o günkü değeri, son fiyatla, kuruş. */
    public function value(string $day): int
    {
        return self::worth($this->ledger->quantity, $this->price->fine) + ($this->pendingRights($day)['value'] ?? 0);
    }

    /**
     * Son bedelliden kalan hak; kalmadıysa null. Süresi dolmuşsa (open: false) değeri sıfırdır.
     *
     * @return array{left: int, price: int, until: string, open: bool, value: int}|null
     */
    public function pendingRights(string $day): ?array
    {
        if ($this->issue === null || $this->rights === 0) {
            return null;
        }
        $open = $day <= $this->issue->until;

        return [
            'left' => $this->rights, 'price' => $this->issue->price, 'until' => $this->issue->until, 'open' => $open,
            'value' => $open ? self::worth($this->rights, max(0, $this->price->fine - $this->issue->price * 1000)) : 0,
        ];
    }

    private static function worth(int $quantity, int $fine): int
    {
        return IntegerMath::mulDiv($quantity, $fine, intdiv(Trade::UNIT * LastPrice::FINE, 100));
    }

    private function split(StockEntry $split): void
    {
        $open = $this->pendingRights($split->day);
        if ($open !== null && $open['open']) {
            throw new RightsRefused(RightsRefused::OPEN, $open['until']);
        }
        $held = $this->ledger->quantity;
        if ($split->merge !== null) {
            $held = IntegerMath::mulDiv($held, $split->merge, self::RATIO);
        }
        $this->issue = $split->rights === null ? null : $split;
        $this->rights = IntegerMath::mulDiv($held, $split->rights ?? 0, self::RATIO);
        $held += IntegerMath::mulDiv($held, $split->bonus ?? 0, self::RATIO);
        // Adet sıfıra yuvarlanırsa maliyet sahipsiz kalırdı.
        if ($held === 0 && $this->ledger->quantity > 0) {
            throw new StockLimit;
        }
        $this->ledger->quantity = $held;
        if ($this->rights > self::MAX_QUANTITY) {
            throw new StockLimit;
        }
    }

    private function spendRights(StockEntry $entry): void
    {
        if ($this->issue === null) {
            throw new RightsRefused(RightsRefused::NONE, $entry->day);
        }
        if ($entry->day > $this->issue->until) {
            throw new RightsRefused(RightsRefused::LATE, $this->issue->until);
        }
        if ($entry->quantity > $this->rights) {
            throw new RightsRefused(RightsRefused::MANY, $entry->day, $this->rights, $entry->quantity);
        }
        if ($entry->kind === StockEntry::RIGHTS_BUY && $entry->price !== $this->issue->price) {
            throw new RightsRefused(RightsRefused::PRICE, $entry->day);
        }
        $this->rights -= $entry->quantity;
    }
}
