<?php

namespace Tests\Unit;

use App\Domain\Stocks\StockMath;
use PHPUnit\Framework\TestCase;

/** Borsa hesaplayıcılarının aritmetiği (ADR 0097). Beklenen sayılar elle hesaplandı. */
class StockMathTest extends TestCase
{
    public function test_leverage_grows_both_ways_and_finds_the_margin_call(): void
    {
        // 50.000 kendi, 50.000 kredi, en az %35 öz kaynak: 50.000 ÷ 0,65 = 76.923,08.
        $l = StockMath::leverage(50_000_00, 50_000_00, 3500);

        $this->assertSame([100_000_00, 20_000, 500], [$l['total'], $l['times'], $l['wipeout_points']]);
        $this->assertSame(['change' => -20, 'left' => 30_000_00, 'points' => -400], $l['rows'][1]);
        $this->assertSame(['change' => 30, 'left' => 80_000_00, 'points' => 600], $l['rows'][5]);
        $this->assertSame(['value' => 76_923_08, 'drop_points' => 231], $l['call']);
    }

    public function test_heavy_credit_leaves_a_debt_and_starts_below_the_margin(): void
    {
        $l = StockMath::leverage(20_000_00, 80_000_00, 2000);
        $this->assertSame(['change' => -30, 'left' => -10_000_00, 'points' => -1500], $l['rows'][0]);
        $this->assertNull($l['call']['drop_points']);   // tam sınırda başlar
        $this->assertNull(StockMath::leverage(1, 1, null)['call']);
    }

    public function test_risk(): void
    {
        $this->assertSame(
            ['cost' => 3_800_00, 'loss' => 500_00, 'loss_points' => 132, 'gain' => 1_000_00, 'gain_points' => 263, 'reward' => 20_000],
            StockMath::risk(380_000, 330_000, 480_000, 1_000_000),
        );
        $this->assertNull(StockMath::risk(380_000, 330_000, null, 1_000_000)['gain']);
    }

    public function test_ratios_are_null_when_not_asked(): void
    {
        $this->assertSame(['pe' => 80_000, 'pb' => 13_300, 'yield_points' => 50], StockMath::ratios(400_000, 50_000, 300_000, 20_000));
        $this->assertSame(['pe' => null, 'pb' => null, 'yield_points' => 50], StockMath::ratios(400_000, null, null, 20_000));
    }

    public function test_bonus_issue_keeps_the_value(): void
    {
        $s = StockMath::split(100_000, 1_000_000, 10_000, 0, 0);   // 10 lot, 100 TL, %100
        $this->assertSame([100_000, 0, 200_000, 500_000], [$s['bonus_lots'], $s['rights_lots'], $s['lots'], $s['price']]);
        $this->assertSame([1_000_00, 1_000_00, 0, 0], [$s['before'], $s['after'], $s['cost'], $s['skipped_loss']]);
    }

    public function test_rights_issue_adds_the_money_paid(): void
    {
        // 100 lot × 30 TL, %50 bedelli 15 TL'den: (30 + 0,5 × 15) ÷ 1,5 = 25 TL.
        $s = StockMath::split(1_000_000, 300_000, 0, 5_000, 150_000);
        $this->assertSame([500_000, 1_500_000, 250_000, 750_00], [$s['rights_lots'], $s['lots'], $s['price'], $s['cost']]);
        $this->assertSame([3_000_00, 3_750_00, 500_00], [$s['before'], $s['after'], $s['skipped_loss']]);
    }

    public function test_largest_allowed_input_does_not_overflow(): void
    {
        $s = StockMath::split(1, 9_999_999_999, 999_999, 999_999, 9_999_999_998);
        $this->assertGreaterThan(0, $s['price']);
        $this->assertGreaterThan(0, StockMath::leverage(1, 99_999_999_999, 9999)['call']['value']);
    }
}
