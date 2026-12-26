<?php

namespace Tests\Unit;

use App\Domain\Stocks\PriceLevels;
use App\Domain\Stocks\StockBook;
use App\Domain\Stocks\StockEntry;
use App\Domain\Stocks\TradeRisk;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Seviyelerin sınırları, bölünmeyle çevrilmesi, risk ve kaldıraç hesabı (ADR 0080). */
class StockLevelsTest extends TestCase
{
    private const WRITTEN = ['target' => 480_000, 'resistance' => 420_000, 'support' => 350_000, 'stop_loss' => 330_000];

    /** @param list<string> $expected */
    #[DataProvider('prices')]
    public function test_alerts_at_the_edges(int $price, array $expected): void
    {
        $this->assertSame($expected, PriceLevels::on('2026-12-01', self::WRITTEN, [])->alerts($price));
    }

    /** @return array<string, array{int, list<string>}> */
    public static function prices(): array
    {
        return [
            'hedefte' => [480_000, ['target']], 'hedefin altında' => [479_999, ['resistance']], 'direnci geçti' => [420_001, ['resistance']], 'dirençte' => [420_000, []],
            'arada' => [380_000, []], 'destekte' => [350_000, []], 'desteği kırdı' => [349_999, ['support']], 'zarar durdurun üstünde' => [330_001, ['support']], 'zarar durdurda' => [330_000, ['stop_loss']],
        ];
    }

    public function test_empty_levels_are_left_out_and_never_alert(): void
    {
        $levels = PriceLevels::on('2026-12-01', ['target' => null, 'resistance' => null, 'support' => 350_000, 'stop_loss' => null], []);
        $this->assertSame([['support' => 350_000], [], ['support']], [$levels->prices, $levels->alerts(900_000), $levels->alerts(1)]);
    }

    public function test_only_later_splits_convert_the_levels(): void
    {
        $split = fn (string $day, ?int $merge = null, ?int $bonus = null, ?int $rights = null, int $price = 0) => new StockEntry(StockEntry::SPLIT, $day, price: $price, merge: $merge, bonus: $bonus, rights: $rights);
        $double = StockBook::RATIO;

        // Yazıldığı günün ve öncesinin bölünmesi zaten fiyattadır.
        $same = PriceLevels::on('2026-12-10', self::WRITTEN, [$split('2026-12-01', bonus: $double), $split('2026-12-10', bonus: $double)]);
        $this->assertSame([self::WRITTEN, false], [$same->prices, $same->converted]);

        $later = PriceLevels::on('2026-12-10', self::WRITTEN, [$split('2026-12-11', bonus: $double)]);
        $this->assertSame([['target' => 240_000, 'resistance' => 210_000, 'support' => 175_000, 'stop_loss' => 165_000], true], [$later->prices, $later->converted]);

        // 10 lot 1 olunca fiyat 10 katı; %100 bedelli 1 TL'den: (48 + 1) / 2.
        $this->assertSame(4_800_000, PriceLevels::on('2026-12-10', self::WRITTEN, [$split('2026-12-11', merge: intdiv($double, 10))])->prices['target']);
        $this->assertSame(245_000, PriceLevels::on('2026-12-10', self::WRITTEN, [$split('2026-12-11', rights: $double, price: 10_000)])->prices['target']);
        // Çok küçük seviye sıfıra inmez.
        $this->assertSame(1, PriceLevels::on('2026-12-10', ['support' => 1], [$split('2026-12-11', bonus: 9 * $double)])->prices['support']);
    }

    public function test_risk_of_a_purchase(): void
    {
        // 100 lot, 38 TL'den; 33'te çıkarsa 500 TL kayıp, 46'da 800 TL kazanç.
        $this->assertSame(
            ['cost' => 380_000, 'loss' => 50_000, 'loss_points' => 132, 'gain' => 80_000, 'gain_points' => 211, 'reward' => 16_000],
            TradeRisk::plan(380_000, 330_000, 460_000, 1_000_000),
        );
        $this->assertSame([null, null, null], array_slice(array_values(TradeRisk::plan(380_000, 330_000, null, 1_000_000)), 3));
        // En büyük girdide taşma yok.
        $this->assertSame(9_999_999_999, TradeRisk::plan(9_999_999_999, 1, null, 10_000)['cost'] * 100 - 1);
    }

    public function test_leverage_grows_gain_and_loss(): void
    {
        // Kullanıcıya verilen örnek: 10.000 kendi, 10.000 kredi; %20 düşüş %40 kayıptır.
        $result = TradeRisk::leverage(1_000_000, 1_000_000);
        $this->assertSame([2_000_000, 20_000, 500], [$result['total'], $result['times'], $result['wipeout']]);
        $rows = array_column($result['rows'], null, 'change');
        $this->assertSame(['change' => -20, 'value' => 1_600_000, 'left' => 600_000, 'points' => -400], $rows[-20]);
        $this->assertSame(['change' => 30, 'value' => 2_600_000, 'left' => 1_600_000, 'points' => 600], $rows[30]);

        // Dörde bir kendi parası: %30 düşüşte para biter, borç kalır.
        $deep = TradeRisk::leverage(1_000_000, 3_000_000);
        $this->assertSame([250, -200_000, -1200], [$deep['wipeout'], $deep['rows'][0]['left'], $deep['rows'][0]['points']]);
    }
}
