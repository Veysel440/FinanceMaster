<?php

namespace Tests\Unit\Debt;

use App\Domain\Debt\LoanSchedule;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LoanScheduleTest extends TestCase
{
    public function test_hand_computed_plan(): void
    {
        // 1.000 ₺, ayda %10, 2 taksit: taksit 1000 × 0,21/0,21… = 576,19.
        $plan = new LoanSchedule(100_000, 57_619, 2);

        $this->assertSame(1000, $plan->basisPoints());
        $this->assertSame(['amount' => 57_619, 'principal' => 47_619, 'interest' => 10_000], $plan->payment(1));
        $this->assertSame(['amount' => 57_619, 'principal' => 52_381, 'interest' => 5_238], $plan->payment(2));
        $this->assertSame(52_381, $plan->balance(1));
    }

    public function test_interest_free_plan(): void
    {
        $plan = new LoanSchedule(120_000, 10_000, 12);

        $this->assertSame('0', $plan->rate);
        $this->assertSame(0, $plan->interestAfter(0));
        $this->assertSame(['amount' => 10_000, 'principal' => 10_000, 'interest' => 0], $plan->payment(7));
    }

    /** Rastgele planlarda kuruş kaybolmaz, borç hiç artmaz, faiz eksi olmaz. */
    public function test_shares_always_add_up(): void
    {
        mt_srand(43);
        for ($i = 0; $i < 300; $i++) {
            $count = mt_rand(1, 360);
            $principal = mt_rand($count, 500_000_000);
            $installment = intdiv($principal, $count) + 1 + mt_rand(0, intdiv($principal, 30));
            $plan = new LoanSchedule($principal, $installment, $count, mt_rand(0, 1) === 1 ? null : $installment);
            $sum = $interest = 0;
            for ($n = 1; $n <= $count; $n++) {
                $p = $plan->payment($n);
                $this->assertGreaterThanOrEqual(0, $p['principal']);
                $this->assertGreaterThanOrEqual(0, $p['interest']);
                $this->assertSame($p['amount'], $p['principal'] + $p['interest']);
                $sum += $p['principal'];
                $interest += $p['interest'];
            }
            $this->assertSame($principal, $sum);
            $this->assertSame($plan->total() - $principal, $interest);
            $this->assertSame($interest, $plan->interestAfter(0));
            $this->assertSame(0, $plan->balance($count));
        }
    }

    /** Bilinen orandan kurulan taksit, aynı oranı geri verir. */
    public function test_finds_the_monthly_rate(): void
    {
        foreach ([99, 289, 425, 850] as $points) {
            foreach ([12, 36, 120] as $count) {
                $r = $points / 10000;
                $installment = (int) round(50_000_000 * $r / (1 - (1 + $r) ** -$count));
                $this->assertSame($points, (new LoanSchedule(50_000_000, $installment, $count))->basisPoints(), "{$points}/{$count}");
            }
        }
    }

    public function test_extra_payment_shortens_or_lightens(): void
    {
        $plan = new LoanSchedule(10_000_000, 1_004_621, 12); // ayda ≈ %3
        $left = $plan->balance(4) - 2_000_000;

        $shorter = LoanSchedule::shorter($left, $plan->rate, $plan->installment);
        $this->assertSame(1_004_621, $shorter->installment);
        $this->assertSame(6, $shorter->count);
        $this->assertLessThanOrEqual($shorter->installment, $shorter->last);
        $this->assertSame($plan->basisPoints(), $shorter->basisPoints());

        $lighter = LoanSchedule::lighter($left, $plan->rate, 8);
        $this->assertSame(8, $lighter->count);
        $this->assertLessThan($plan->installment, $lighter->installment);
        $this->assertSame($plan->basisPoints(), $lighter->basisPoints());
        // Kısaltmak her zaman daha az faiz demektir.
        $this->assertLessThan($lighter->interestAfter(0), $shorter->interestAfter(0));
    }

    public function test_interest_free_extra_payment(): void
    {
        $plan = LoanSchedule::lighter(10_000, '0', 3);

        $this->assertSame([3334, 3, 3332, 0], [$plan->installment, $plan->count, $plan->last, $plan->interestAfter(0)]);
    }

    /** @return array<string, array{int, int, int, int|null}> */
    public static function invalid(): array
    {
        return [
            'toplam krediden az' => [100_000, 9_999, 10, null],
            'oran %100 üstü' => [1_000, 100_000, 12, null],
            'sıfır taksit' => [1_000, 0, 12, null],
            'sayı sınırı' => [1_000, 1_000, 361, null],
            'son taksit büyük' => [1_000, 600, 2, 601],
        ];
    }

    #[DataProvider('invalid')]
    public function test_rejects_impossible_plans(int $principal, int $installment, int $count, ?int $last): void
    {
        $this->expectException(InvalidArgumentException::class);
        new LoanSchedule($principal, $installment, $count, $last);
    }
}
