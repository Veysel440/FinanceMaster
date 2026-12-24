<?php

namespace Tests\Unit;

use App\Domain\Money\Currency;
use App\Domain\Money\IntegerMath;
use App\Domain\Money\Money;
use App\Domain\Money\MoneyAllocator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Kuruş kaybetmeden dağıtım (ADR 0072). */
class MoneyAllocatorTest extends TestCase
{
    /** @return array<string, array{int, non-empty-list<int>, list<int>}> */
    public static function cases(): array
    {
        return [
            '100 ₺ üçe' => [10000, [1, 1, 1], [3334, 3333, 3333]],
            '1 kuruş üçe' => [1, [1, 1, 1], [1, 0, 0]],
            'artan kuruş en büyük kalana' => [100, [1, 1, 4], [17, 17, 66]],
            'sıfır oran pay almaz' => [1, [0, 1, 0], [0, 1, 0]],
            'sıfır tutar' => [0, [2, 3], [0, 0]],
            'eksi tutar' => [-10000, [1, 1, 1], [-3334, -3333, -3333]],
            'tek pay' => [777, [5], [777]],
            'çarpımı 64 biti aşar' => [900_000_000_000_000_001, [300_000_000_000_000_000, 100_000_000_000_000_000], [675_000_000_000_000_001, 225_000_000_000_000_000]],
        ];
    }

    /**
     * @param  non-empty-list<int>  $ratios
     * @param  list<int>  $expected
     */
    #[DataProvider('cases')]
    public function test_splits_without_losing_a_minor_unit(int $total, array $ratios, array $expected): void
    {
        $this->assertSame($expected, MoneyAllocator::split($total, $ratios));
        $this->assertSame($expected, array_map(fn (Money $m) => $m->minor, MoneyAllocator::allocate(Money::ofMinor($total, Currency::USD), $ratios)));
        $this->assertSame(Currency::USD, MoneyAllocator::allocate(Money::ofMinor($total, Currency::USD), $ratios)[0]->currency);
    }

    public function test_random_splits_keep_the_total_and_stay_within_one_minor_unit(): void
    {
        $rng = new Randomizer(new Mt19937(72));
        for ($n = 0; $n < 3000; $n++) {
            $total = $rng->getInt(-1_000_000, 1_000_000);
            $ratios = array_map(fn () => $rng->getInt(0, 5000), range(1, $rng->getInt(1, 20)));
            $ratios[0]++;
            $parts = MoneyAllocator::split($total, $ratios);

            $this->assertSame($total, array_sum($parts));
            $this->assertSame(array_map(fn (int $p) => -$p, $parts), MoneyAllocator::split(-$total, $ratios));
            foreach ($parts as $i => $part) {
                // |pay − tam pay| < 1 kuruş, tam sayıyla.
                $this->assertLessThan(array_sum($ratios), abs($part * array_sum($ratios) - $total * $ratios[$i]));
            }
        }
    }

    /** @return array<string, array{list<int>}> */
    public static function invalid(): array
    {
        return ['boş' => [[]], 'hepsi sıfır' => [[0, 0]], 'eksi oran' => [[3, -1]]];
    }

    /** @param  list<int>  $ratios */
    #[DataProvider('invalid')]
    public function test_invalid_ratios_are_rejected(array $ratios): void
    {
        $this->expectException(InvalidArgumentException::class);
        MoneyAllocator::split(100, $ratios);
    }

    public function test_quotient_and_rest_match_exact_arithmetic(): void
    {
        $rng = new Randomizer(new Mt19937(7));
        for ($n = 0; $n < 1000; $n++) {
            [$a, $c] = [$rng->getInt(0, 10 ** 17), $rng->getInt(1, 10 ** 17)];
            $b = $rng->getInt(0, min($c, 10 ** 17));
            [$quotient, $rest] = IntegerMath::divMod($a, $b, $c);
            $product = bcmul((string) $a, (string) $b);
            $this->assertSame([bcdiv($product, (string) $c, 0), bcmod($product, (string) $c)], [(string) $quotient, (string) $rest]);
        }
    }
}
