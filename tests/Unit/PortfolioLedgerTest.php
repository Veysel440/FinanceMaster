<?php

namespace Tests\Unit;

use App\Domain\Market\MarketSymbol;
use App\Domain\Money\IntegerMath;
use App\Domain\Portfolio\Ledger;
use App\Domain\Portfolio\Oversold;
use App\Domain\Portfolio\Trade;
use App\Http\Support\DecimalInput;
use App\View\AssetText;
use App\View\PortfolioView;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Portföy hesabı (ADR 0040): tam sayı bölme, ortalama maliyet, girdi ve metin. */
class PortfolioLedgerTest extends TestCase
{
    private function trade(bool $sell, int $quantity, int $price, int $fee = 0): Trade
    {
        return new Trade(1, $sell, '2026-12-01', $quantity, $price, $fee);
    }

    /** @return array<string, array{int, int, int, int}> */
    public static function divisions(): array
    {
        return [
            'tam' => [6, 4, 3, 8],
            'yarım yukarı' => [1, 1, 2, 1],
            'yarımın altı aşağı' => [1, 49, 100, 0],
            'yarım tam' => [1, 50, 100, 1],
            'sıfır' => [0, 999, 7, 0],
            'sıfırla çarpım' => [999, 0, 7, 0],
            // Çarpım 64 bite sığmaz: 4·10¹⁴ × 3·10¹³ = 1,2·10²⁸.
            'büyük çarpım' => [400_000_000_000_000, 30_000_000_000_000, 60_000_000_000_000, 200_000_000_000_000],
            'büyük çarpım, yuvarlama' => [400_000_000_000_001, 19_999_999_999_999, 20_000_000_000_000, 399_999_999_999_981],
        ];
    }

    #[DataProvider('divisions')]
    public function test_mul_div_is_exact(int $a, int $b, int $c, int $expected): void
    {
        $this->assertSame($expected, IntegerMath::mulDiv($a, $b, $c));
    }

    public function test_mul_div_matches_plain_arithmetic(): void
    {
        mt_srand(40);
        for ($i = 0; $i < 2000; $i++) {
            [$a, $b, $c] = [mt_rand(0, 2_000_000_000), mt_rand(0, 2_000_000_000), mt_rand(1, 2_000_000_000)];
            $this->assertSame(intdiv($a * $b, $c) + (($a * $b % $c) * 2 >= $c ? 1 : 0), IntegerMath::mulDiv($a, $b, $c));
        }
    }

    /** @return array<string, array{int, int, int}> */
    public static function badDivisions(): array
    {
        return ['a' => [-1, 1, 1], 'b' => [1, -1, 1], 'sıfıra bölme' => [1, 1, 0]];
    }

    #[DataProvider('badDivisions')]
    public function test_mul_div_refuses_negatives_and_zero(int $a, int $b, int $c): void
    {
        $this->expectException(InvalidArgumentException::class);
        IntegerMath::mulDiv($a, $b, $c);
    }

    public function test_gross_and_cash(): void
    {
        // 2,5 gr × 6.000,1234 TL = 15.000,3085 TL.
        $this->assertSame(1500031, $this->trade(false, 25000, 60001234)->gross());
        $this->assertSame(-1510031, $this->trade(false, 25000, 60001234, 10000)->cash());
        $this->assertSame(1490031, $this->trade(true, 25000, 60001234, 10000)->cash());
    }

    public function test_cost_is_the_weighted_average_and_fees_count(): void
    {
        $l = new Ledger;
        $l->apply($this->trade(false, 100000, 50000000, 50000));   // 10 gr × 5.000 + 500 = 50.500
        $l->apply($this->trade(false, 50000, 80000000));           //  5 gr × 8.000       = 40.000
        $this->assertSame([150000, 9050000], [$l->quantity, $l->cost]);

        // 6 gr satış: 6/15 × 90.500 = 36.200 maliyet; 6 × 9.000 − 200 = 53.800 gelir.
        $this->assertSame(1760000, $l->apply($this->trade(true, 60000, 90000000, 20000)));
        $this->assertSame([90000, 5430000, 1760000], [$l->quantity, $l->cost, $l->realised]);
        // Kalanın ortalaması değişmez: 54.300 / 9 = 90.500 / 15.
        $this->assertSame(9050000 * 9, $l->cost * 15);
    }

    public function test_selling_everything_leaves_no_cost_behind(): void
    {
        $l = new Ledger;
        $l->apply($this->trade(false, 30000, 33333333));
        $l->apply($this->trade(true, 10000, 33333333));
        $l->apply($this->trade(true, 10000, 33333333));
        $l->apply($this->trade(true, 10000, 33333333));
        $this->assertSame([0, 0], [$l->quantity, $l->cost]);
    }

    public function test_selling_more_than_held_is_refused(): void
    {
        $l = new Ledger;
        $l->apply($this->trade(false, 10000, 1));
        $l->apply($this->trade(true, 10000, 1));
        try {
            $l->apply($this->trade(true, 1, 1));
            $this->fail('Fazla satış kabul edildi.');
        } catch (Oversold $e) {
            $this->assertSame([0, 1], [$e->held, $e->trade->quantity]);
        }
    }

    /** Rastgele defterlerde her adımda: maliyet = yatırılan + kâr; hiçbir şey eksiye düşmez. */
    public function test_cost_always_equals_invested_plus_realised(): void
    {
        mt_srand(6);
        for ($run = 0; $run < 100; $run++) {
            $l = new Ledger;
            $cash = $gains = 0;
            for ($i = 0; $i < 40; $i++) {
                $sell = $l->quantity > 0 && mt_rand(0, 2) === 0;
                $t = $this->trade($sell, mt_rand(1, $sell ? $l->quantity : 99_999_999), mt_rand(1, 500_000_000), mt_rand(0, 90000));
                $gains += $l->apply($t);
                $cash += $t->cash();
                $this->assertSame([-$cash, $gains], [$l->invested(), $l->realised]);
                $this->assertGreaterThanOrEqual(0, $l->cost);
                $this->assertTrue($l->quantity > 0 || $l->cost === 0);
            }
        }
    }

    /** @return array<string, array{mixed, string, mixed}> */
    public static function inputs(): array
    {
        return [
            'tam sayı' => ['5', 'tr', '5'],
            'virgül' => ['12,5', 'tr', '12.5'],
            'nokta da ondalık' => ['12.5', 'tr', '12.5'],
            'üç basamak, Türkçe virgül' => ['1,234', 'tr', '1.234'],
            'üç basamak, Türkçe nokta' => ['1.234', 'tr', '1234'],
            'üç basamak, İngilizce virgül' => ['1,234', 'en', '1234'],
            'üç basamak, İngilizce nokta' => ['1.234', 'en', '1.234'],
            'sıfırla başlayan binlik olamaz' => ['0.125', 'tr', '0.125'],
            'dört basamak' => ['0,1234', 'en', '0.1234'],
            'ikisi birden' => ['6.065,4321', 'tr', '6065.4321'],
            'ikisi birden, İngilizce yazım' => ['6,065.43', 'tr', '6065.43'],
            'yinelenen ayraç' => ['1.234.567', 'en', '1234567'],
            'birim ve boşluk' => [' 2,5 gr ', 'tr', '2.5'],
            'lira' => ['₺6.065,10', 'tr', '6065.10'],
            'lira yazıyla' => ['6065 TL', 'tr', '6065'],
            'baştaki ayraç' => [',5', 'tr', '0.5'],
            'sondaki ayraç' => ['5,', 'tr', '5'],
            'boş' => ['', 'tr', ''],
            'bozuk grup' => ['1.23.456', 'tr', '1.23.456'],
            'iki ondalık ayraç' => ['1.234,5,6', 'tr', '1.234,5,6'],
            'yalnız ayraç' => [',', 'tr', ','],
            'eksi reddedilsin diye durur' => ['-5', 'tr', '-5'],
            'harf' => ['beş', 'tr', 'beş'],
            'üs gösterimi' => ['1e5', 'tr', '1e5'],
            'dizi' => [['1'], 'tr', ['1']],
            'null' => [null, 'tr', null],
        ];
    }

    #[DataProvider('inputs')]
    public function test_decimal_input_follows_the_language(mixed $value, string $locale, mixed $expected): void
    {
        $this->assertSame($expected, DecimalInput::normalize($value, $locale));
    }

    public function test_decimal_text_reads_back_to_the_same_value(): void
    {
        foreach ([1, 10, 12345, 1234000, 12345000, 12340000, 9999999999] as $scaled) {
            foreach (['tr', 'en'] as $locale) {
                foreach ([true, false] as $grouped) {
                    $text = AssetText::decimal($scaled, $locale, $grouped);
                    [$whole, $fraction] = [...explode('.', (string) DecimalInput::normalize($text, $locale)), ''];
                    $this->assertSame($scaled, (int) $whole * 10000 + (int) str_pad($fraction, 4, '0'), "{$locale}: {$text}");
                }
            }
        }
        $this->assertSame(['1.234,5', '1234.5'], [AssetText::decimal(12345000, 'tr'), AssetText::decimal(12345000, 'en', false)]);
    }

    public function test_percent_is_signed_and_rounded(): void
    {
        $this->assertSame(['+%12,4', '-%0,1', '%0,0', '12.3%', '+100.0%'], [
            AssetText::percent(124, 'tr'), AssetText::percent(-1, 'tr'), AssetText::percent(0, 'tr'),
            AssetText::percent(123, 'en', signed: false), AssetText::percent(1000, 'en'),
        ]);
        // 17,647 tek seferde yuvarlanır (önce 17,65, sonra 17,7 olmaz).
        $this->assertSame([176, -176, 0, null], [PortfolioView::ratio(9000, 51000), PortfolioView::ratio(-9000, 51000), PortfolioView::ratio(0, 5), PortfolioView::ratio(5, 0)]);
    }

    public function test_only_struck_coins_are_counted_by_piece(): void
    {
        $coins = array_filter(MarketSymbol::cases(), fn (MarketSymbol $s) => $s->isCoin());
        $this->assertSame(['quarter', 'half', 'full', 'republic'], array_column($coins, 'value'));
    }
}
