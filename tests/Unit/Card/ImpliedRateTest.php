<?php

namespace Tests\Unit\Card;

use App\Domain\Card\ImpliedRate;
use App\Domain\Card\InstallmentSchedule;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ImpliedRateTest extends TestCase
{
    private function rate(int $cash, int $total, int $count): ?int
    {
        return ImpliedRate::monthlyBasisPoints($cash, new InstallmentSchedule(Money::ofMinor($total, Currency::TRY), $count, CarbonImmutable::parse('2026-12-10'), null));
    }

    /** @return array<string, array{int, int, int, int|null}> */
    public static function cases(): array
    {
        return [
            // 2 taksit: 100 + 100/(1+i) = 190,91 → i = %10.
            'iki taksit %10' => [19091, 20000, 2, 1000],
            // 3 taksit: 100 + 100/1,05 + 100/1,05² = 285,94.
            'üç taksit %5' => [28594, 30000, 3, 500],
            'aynı fiyat' => [30000, 30000, 3, 0],
            'taksit daha ucuz' => [31000, 30000, 3, 0],
            // 100 + 100/2 = 150 → tam sınır; daha ucuz peşin sınırı aşar.
            'ayda %100' => [15000, 20000, 2, 10000],
            'ayda %100 üstü' => [14000, 20000, 2, null],
        ];
    }

    #[DataProvider('cases')]
    public function test_known_rates(int $cash, int $total, int $count, ?int $expected): void
    {
        $this->assertSame($expected, $this->rate($cash, $total, $count));
    }

    /** Peşin fiyatı bilinen orandan üretir, hesap aynı oranı geri bulmalıdır. */
    public function test_recovers_the_rate_used_to_build_the_cash_price(): void
    {
        foreach ([2, 6, 12, 36] as $count) {
            foreach ([25, 199, 425, 1500] as $points) {
                $monthly = 1_000_000;
                $cash = 0.0;
                for ($k = 0; $k < $count; $k++) {
                    $cash += $monthly / (1 + $points / 10000) ** $k;
                }
                $this->assertSame($points, $this->rate((int) round($cash), $monthly * $count, $count), "{$count} taksit, {$points}");
            }
        }
    }
}
