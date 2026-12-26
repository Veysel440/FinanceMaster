<?php

namespace Tests\Unit;

use App\Domain\Portfolio\Oversold;
use App\Domain\Portfolio\Trade;
use App\Domain\Stocks\LastPrice;
use App\Domain\Stocks\RightsRefused;
use App\Domain\Stocks\StockBook;
use App\Domain\Stocks\StockEntry;
use App\Domain\Stocks\StockLimit;
use App\Services\Stocks\StockPortfolio;
use App\Services\Stocks\StockTrades;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Hisse defteri (ADR 0078): bölünme, bedelli hakkı, son fiyat, ortalama maliyet ve sınırlar. */
class StockBookTest extends TestCase
{
    private static int $id = 0;

    private static function buy(string $day, int $lots, int $price, int $fee = 0): StockEntry
    {
        return new StockEntry(StockEntry::BUY, $day, ++self::$id, $lots * Trade::UNIT, $price, $fee);
    }

    private static function sell(string $day, int $lots, int $price, int $fee = 0): StockEntry
    {
        return new StockEntry(StockEntry::SELL, $day, ++self::$id, $lots * Trade::UNIT, $price, $fee);
    }

    /** Oranlar yüzde: %100 bedelsiz → 100. */
    private static function split(string $day, ?int $bonus = null, ?int $cut = null): StockEntry
    {
        return new StockEntry(StockEntry::SPLIT, $day, ++self::$id,
            merge: $cut === null ? null : StockBook::RATIO - $cut * 100_000, bonus: $bonus === null ? null : $bonus * 100_000);
    }

    /** Bedelli: oranlar yüzde, kullanım fiyatı 1 TL, son gün 20 Şubat. */
    private static function rights(int $percent, ?int $bonus = null, ?int $cut = null, string $day = '2026-02-02', string $until = '2026-02-20'): StockEntry
    {
        return new StockEntry(StockEntry::SPLIT, $day, ++self::$id, price: Trade::UNIT, merge: $cut === null ? null : StockBook::RATIO - $cut * 100_000,
            bonus: $bonus === null ? null : $bonus * 100_000, rights: $percent * 100_000, until: $until);
    }

    private static function useRights(int $lots, string $day = '2026-02-10', int $price = Trade::UNIT): StockEntry
    {
        return new StockEntry(StockEntry::RIGHTS_BUY, $day, ++self::$id, $lots * Trade::UNIT, $price);
    }

    private static function sellRights(int $lots, int $price, string $day = '2026-02-10', int $fee = 0): StockEntry
    {
        return new StockEntry(StockEntry::RIGHTS_SELL, $day, ++self::$id, $lots * Trade::UNIT, $price, $fee);
    }

    private static function price(string $day, int $price): StockEntry
    {
        return new StockEntry(StockEntry::PRICE, $day, price: $price);
    }

    /** @param  list<StockEntry>  $entries */
    private static function book(array $entries, string $until = '9999-12-31'): StockBook
    {
        $book = new StockBook;
        foreach (StockPortfolio::sorted($entries) as $entry) {
            if ($entry->day <= $until) {
                $book->apply($entry);
            }
        }

        return $book;
    }

    /** @return array<string, array{0: list<StockEntry>, 1: int, 2: int, 3: int, 4?: int, 5?: string}> Satırlar, lot, değer, maliyet (kuruş), satış kârı, hangi gün. */
    public static function ledgers(): array
    {
        $fifty = 50 * Trade::UNIT;

        return [
            'bedelsiz, yeni fiyat yok: değer aynı' => [[self::buy('2026-01-05', 100, $fifty), self::split('2026-02-02', bonus: 100)], 200, 500_000, 500_000],
            'bölünmeden önceki gün etkilenmez' => [[self::buy('2026-01-05', 100, $fifty), self::split('2026-02-02', bonus: 100)], 100, 500_000, 500_000, 0, '2026-02-01'],
            'sonradan hatırlanan eski alış da bölünür' => [[self::buy('2026-01-05', 100, $fifty), self::split('2026-02-02', bonus: 900), self::buy('2026-01-20', 50, $fifty)], 1500, 750_000, 750_000],
            '5 lot 1 lot olur' => [[self::buy('2026-01-05', 100, 2 * Trade::UNIT), self::split('2026-02-02', cut: 80)], 20, 20_000, 20_000],
            'aynı gün önce azaltım, sonra bedelsiz' => [[self::buy('2026-01-05', 100, 2 * Trade::UNIT), self::split('2026-02-02', bonus: 400, cut: 80)], 100, 20_000, 20_000],
            'bölünme günü yapılan satış bölünmüş adettendir' => [[self::buy('2026-01-05', 100, $fifty), self::split('2026-02-02', bonus: 100), self::sell('2026-02-02', 100, 26 * Trade::UNIT)], 100, 260_000, 250_000, 10_000],
            'açılış: fiyat ile maliyet ayrı' => [[new StockEntry(StockEntry::OPENING, '2026-01-05', 1, 500 * Trade::UNIT, 60 * Trade::UNIT, 2_118_500), self::price('2026-01-05', 60 * Trade::UNIT)], 500, 3_000_000, 2_118_500],
            'açılışın maliyeti yuvarlanmaz' => [[new StockEntry(StockEntry::OPENING, '2026-01-05', 1, 300_000 * Trade::UNIT, 4 * Trade::UNIT, 100_000_000), self::price('2026-01-05', 4 * Trade::UNIT)], 300_000, 120_000_000, 100_000_000],
            'yazılan fiyat aynı günkü alışı geçer' => [[self::buy('2026-01-05', 10, $fifty), self::price('2026-01-05', 55 * Trade::UNIT)], 10, 55_000, 50_000],
            'eski güne yazılan fiyat yenisini ezmez' => [[self::buy('2026-01-05', 10, $fifty), self::price('2026-01-04', 20 * Trade::UNIT)], 10, 50_000, 50_000],
            'masraf maliyete eklenir, satışta düşer' => [[self::buy('2026-01-05', 10, $fifty, 1_000), self::sell('2026-01-06', 10, $fifty, 1_000)], 0, 0, 0, -2_000],
        ];
    }

    /** @param  list<StockEntry>  $entries */
    #[DataProvider('ledgers')]
    public function test_quantity_value_and_cost(array $entries, int $lots, int $value, int $cost, int $gain = 0, string $until = '9999-12-31'): void
    {
        $book = self::book($entries, $until);

        $this->assertSame([$lots * Trade::UNIT, $value, $cost, $gain], [$book->ledger->quantity, $book->value('9999-12-31'), $book->ledger->cost, $book->ledger->realised]);
    }

    /** @return array<string, array{0: list<StockEntry>, 1: string, 2: int, 3: int, 4: int, 5?: int}> Satırlar, gün, lot, değer, maliyet, kâr. Planın 8. bölümündeki tablo. */
    public static function rightsIssues(): array
    {
        $lot = fn (int $price) => self::buy('2026-01-05', 100, $price);
        $listed = [$lot(191_200), self::rights(300)];

        return [
            'karar yok: değer bölünmeden önceki gibi' => [$listed, '2026-02-10', 100, 191_200, 191_200],
            'son gün hâlâ geçerli' => [$listed, '2026-02-20', 100, 191_200, 191_200],
            'süre geçti' => [$listed, '2026-02-21', 100, 55_300, 191_200],
            'bölünmeden önceki gün' => [$listed, '2026-02-01', 100, 191_200, 191_200],
            'hepsi kullanıldı' => [[...$listed, self::useRights(300)], '2026-03-01', 400, 221_200, 221_200],
            'hepsi satıldı' => [[...$listed, self::sellRights(300, 45_300)], '2026-02-10', 100, 55_300, 55_300],
            'bir kısmı satıldı, kalanı bekliyor' => [[...$listed, self::sellRights(100, 45_300)], '2026-02-10', 100, 145_900, 145_900],
            'bir kısmı kullanıldı, bir kısmı satıldı' => [[...$listed, self::useRights(100), self::sellRights(200, 45_300)], '2026-03-01', 200, 110_600, 110_600],
            'maliyeti aşan hak parası kârdır' => [[...$listed, self::sellRights(300, 100_000, fee: 500)], '2026-03-01', 100, 55_300, 0, 108_300],
            'azaltım ve bedelli birlikte' => [[$lot(20_000), self::rights(400, cut: 80), self::useRights(80)], '2026-03-01', 100, 28_000, 28_000],
            'bedelsiz ve bedelli: hak bedelsiz lottan doğmaz' => [[$lot(100_000), self::rights(100, bonus: 100), self::useRights(100)], '2026-03-01', 300, 110_000, 110_000],
            'fiyat kullanım fiyatının altında: hak değersiz' => [[$lot(15_000), self::rights(100, bonus: 100)], '2026-02-10', 200, 15_000, 15_000],
            'hak satışı ve kullanımı hissenin fiyatı sayılmaz' => [[...$listed, self::price('2026-02-05', 60_000), self::useRights(100), self::sellRights(200, 500)], '2026-02-10', 200, 120_000, 200_200],
            'hisse satılsa da hak kalır' => [[...$listed, self::sell('2026-02-05', 100, 55_300)], '2026-02-10', 0, 135_900, 0, -135_900],
            'bölünme günü alınan lotun hakkı yoktur' => [[...$listed, self::buy('2026-02-02', 100, 55_300)], '2026-02-10', 200, 246_500, 246_500],
            'sonradan hatırlanan eski alışın da hakkı doğar' => [[...$listed, self::buy('2026-01-20', 100, 191_200), self::useRights(600)], '2026-03-01', 800, 442_400, 442_400],
        ];
    }

    /** @param  list<StockEntry>  $entries */
    #[DataProvider('rightsIssues')]
    public function test_rights_issue_keeps_the_value_until_the_rights_are_gone(array $entries, string $day, int $lots, int $value, int $cost, int $gain = 0): void
    {
        $book = self::book($entries, $day);

        $this->assertSame([$lots * Trade::UNIT, $value, $cost, $gain], [$book->ledger->quantity, $book->value($day), $book->ledger->cost, $book->ledger->realised]);
    }

    /** @return array<string, array{list<StockEntry>, string}> */
    public static function refusedRights(): array
    {
        $listed = [self::buy('2026-01-05', 100, 191_200), self::rights(300)];

        return [
            'doğandan fazla' => [[...$listed, self::useRights(200), self::sellRights(101, 45_300)], RightsRefused::MANY],
            'bedelli yok' => [[$listed[0], self::useRights(1)], RightsRefused::NONE],
            'bedelliden önceki gün' => [[...$listed, self::useRights(1, '2026-02-01')], RightsRefused::NONE],
            'son günden sonra' => [[...$listed, self::sellRights(1, 45_300, '2026-02-21')], RightsRefused::LATE],
            'başka fiyattan kullanım' => [[...$listed, self::useRights(1, price: 20_000)], RightsRefused::PRICE],
            'hak bitmeden yeni bölünme' => [[...$listed, self::split('2026-02-20', bonus: 100)], RightsRefused::OPEN],
        ];
    }

    /** @param  list<StockEntry>  $entries */
    #[DataProvider('refusedRights')]
    public function test_impossible_use_of_rights_is_refused(array $entries, string $reason): void
    {
        try {
            StockBook::validate(StockPortfolio::sorted($entries));
            $this->fail('Kabul edilmemeliydi.');
        } catch (RightsRefused $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    public function test_a_new_split_is_allowed_once_the_rights_are_used_or_expired(): void
    {
        $listed = [self::buy('2026-01-05', 100, 191_200), self::rights(300)];
        foreach ([[...$listed, self::useRights(300), self::split('2026-02-15', bonus: 100)], [...$listed, self::split('2026-02-21', bonus: 100)]] as $entries) {
            StockBook::validate(StockPortfolio::sorted($entries));
            $this->assertNull(self::book($entries)->pendingRights('2026-02-21'));
        }
    }

    public function test_opening_gain_from_before_tracking_is_kept_apart(): void
    {
        $book = self::book([new StockEntry(StockEntry::OPENING, '2026-01-05', 1, 100 * Trade::UNIT, 60 * Trade::UNIT, 400_000), self::price('2026-01-05', 60 * Trade::UNIT)]);

        $this->assertSame(200_000, $book->carried);
        $this->assertSame(0, $book->ledger->realised);
    }

    public function test_selling_more_than_held_after_a_split_is_refused(): void
    {
        $this->expectException(Oversold::class);
        self::book([self::buy('2026-01-05', 100, 50 * Trade::UNIT), self::split('2026-02-02', bonus: 50), self::sell('2026-02-03', 151, 30 * Trade::UNIT)]);
    }

    /** @return array<string, array{list<StockEntry>}> */
    public static function beyondLimits(): array
    {
        $most = intdiv(StockBook::MAX_QUANTITY, Trade::UNIT);

        return [
            'adet' => [[self::buy('2026-01-05', $most, 1), self::split('2026-02-02', bonus: 100_000)]],
            'hak' => [[self::buy('2026-01-05', $most, 1), self::rights(101)]],
            'değer' => [[self::buy('2026-01-05', $most, 1), self::price('2026-01-06', 999_999 * Trade::UNIT)]],
            'fiyat' => [[self::buy('2026-01-05', 1000, 999_999 * Trade::UNIT), self::split('2026-02-02', cut: 99)]],
            'sıfıra inen adet' => [[new StockEntry(StockEntry::BUY, '2026-01-05', 1, 1, Trade::UNIT * 1000), self::split('2026-02-02', cut: 80)]],
        ];
    }

    /** @param  list<StockEntry>  $entries */
    #[DataProvider('beyondLimits')]
    public function test_results_outside_the_limits_are_refused(array $entries): void
    {
        $this->expectException(StockLimit::class);
        StockBook::validate($entries);
    }

    /** Okuma, sonradan ezilen fiyatı atlayabilir; kaydedilmiş defter bu yüzden açılamaz olmamalı. */
    public function test_a_valid_ledger_can_be_read_without_its_older_prices(): void
    {
        $entries = [self::buy('2026-01-05', 1000, 999_999 * Trade::UNIT), self::price('2026-01-06', 1), self::split('2026-02-02', cut: 99), self::price('2026-02-03', 50 * Trade::UNIT)];
        StockBook::validate($entries);
        unset($entries[1]);

        $this->assertSame(50_000, self::book(array_values($entries))->value('9999-12-31'));
    }

    /** Rastgele defterlerde: maliyet = ödenen − alınan + kâr; bölünme değeri değiştirmez. */
    public function test_random_ledgers_balance(): void
    {
        mt_srand(78);
        $sales = $splits = $rightsUsed = 0;
        for ($i = 0; $i < 2000; $i++) {
            $book = new StockBook;
            $paid = 0;
            for ($n = 0; $n < 20; $n++) {
                $held = $book->ledger->quantity;
                $kind = $held === 0 ? 0 : mt_rand(0, 3);
                $price = mt_rand(1, 9_999_999);
                if ($kind === 0) {
                    $entry = new StockEntry(StockEntry::BUY, '2026-01-05', $n, mt_rand(1, 50_000_000), $price, mt_rand(0, 5000));
                    $paid -= $entry->cash();
                    $book->apply($entry);
                } elseif ($kind === 1) {
                    $entry = new StockEntry(StockEntry::SELL, '2026-01-05', $n, mt_rand(0, 3) === 0 ? $held : mt_rand(1, $held), $price, 0);
                    $paid -= $entry->cash();
                    $book->apply($entry);
                    $sales++;
                } elseif ($kind === 2) {
                    $book->apply(new StockEntry(StockEntry::PRICE, '2026-01-05', price: $price));
                } elseif ($held > 1000 * Trade::UNIT && $held < 10_000_000 * Trade::UNIT && $book->price->price() > 100) {
                    $before = $book->value('9999-12-31');
                    $rights = mt_rand(0, 2) === 0 ? null : mt_rand(1, 20_000_000);
                    $book->apply(new StockEntry(StockEntry::SPLIT, '2026-01-05', $n,
                        price: $rights === null ? 0 : mt_rand(1, 50_000), merge: mt_rand(0, 1) ? mt_rand(1_000_000, 9_999_999) : null, bonus: mt_rand(1, 30_000_000), rights: $rights, until: $rights === null ? '' : '9999-12-31'));
                    // Yuvarlama: adette yarım on binde bir lot, fiyatta on milyonda bir TL.
                    $this->assertLessThanOrEqual(3 + intdiv($book->price->price(), 20_000) + intdiv($book->ledger->quantity, 100 * Trade::UNIT * 1000), abs($book->value('9999-12-31') - $before));
                    $splits++;
                    // Hakkın bir kısmı kullanılır, kalanı satılır: sonraki bölünmeye açık hak kalmaz.
                    $left = $book->pendingRights('2026-01-05');
                    if ($left !== null) {
                        $used = mt_rand(0, $left['left']);
                        foreach ([[StockEntry::RIGHTS_BUY, $used, $left['price']], [StockEntry::RIGHTS_SELL, $left['left'] - $used, mt_rand(1, 90_000)]] as [$side, $quantity, $unit]) {
                            if ($quantity > 0) {
                                $entry = new StockEntry($side, '2026-01-05', $n, $quantity, $unit);
                                $paid -= $entry->cash();
                                $book->apply($entry);
                                $rightsUsed++;
                            }
                        }
                        $this->assertNull($book->pendingRights('2026-01-05'));
                    }
                }
                $this->assertSame($paid + $book->ledger->realised, $book->ledger->cost);
                $this->assertGreaterThanOrEqual(0, $book->ledger->cost);
                $this->assertTrue($book->ledger->quantity > 0 || $book->ledger->cost === 0);
            }
        }
        $this->assertGreaterThan(1000, min($sales, $splits, $rightsUsed));
    }

    /** @return array<string, array{int, bool}> Son fiyat 50 TL. */
    public static function jumps(): array
    {
        return ['aynı' => [500_000, false], '%20 yukarı' => [600_000, false], '%20 aşağı' => [400_000, false], 'biraz üstü' => [600_001, true], 'biraz altı' => [399_999, true], 'yarısı' => [250_000, true]];
    }

    #[DataProvider('jumps')]
    public function test_a_price_more_than_a_fifth_away_is_questioned(int $price, bool $asked): void
    {
        $last = new LastPrice;
        $last->apply(self::price('2026-01-05', 500_000));

        $this->assertSame($asked, StockTrades::jump($price, $last) !== null);
        $this->assertNull(StockTrades::jump($price, null));
    }
}
