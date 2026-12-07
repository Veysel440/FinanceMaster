<?php

namespace Tests\Unit\Card;

use App\Domain\Card\InstallmentSchedule;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InstallmentScheduleTest extends TestCase
{
    private function schedule(string $total, int $count, string $purchase = '2026-03-20', ?string $anchor = '2026-04-15'): InstallmentSchedule
    {
        return new InstallmentSchedule(
            Money::of($total, Currency::TRY),
            $count,
            CarbonImmutable::parse($purchase),
            $anchor ? CarbonImmutable::parse($anchor) : null,
        );
    }

    /** @return array<string, array{string, int}> */
    public static function totals(): array
    {
        return [
            'tam bölünen' => ['12000.00', 12],
            'kuruşlu' => ['1000.00', 3],
            'tek kuruş artan' => ['100.01', 2],
            'büyük tutar' => ['999999999.99', 36],
            'en küçük' => ['0.02', 2],
        ];
    }

    #[DataProvider('totals')]
    public function test_installments_always_add_up_to_the_total(string $total, int $count): void
    {
        $schedule = $this->schedule($total, $count);
        $sum = 0;
        for ($i = 1; $i <= $count; $i++) {
            $sum += $schedule->amount($i)->minor;
            // Taksitler en fazla bölünemeyen kuruş kadar farklıdır.
            $this->assertLessThan($count, abs($schedule->amount($i)->minor - $schedule->amount($count)->minor));
        }

        $this->assertSame(Money::of($total, Currency::TRY)->minor, $sum);
        $this->assertSame(Money::of($total, Currency::TRY)->minor, $schedule->remainingFrom(1)->minor);
    }

    public function test_leftover_cents_go_to_the_first_installment(): void
    {
        $schedule = $this->schedule('1000.00', 3);

        $this->assertSame('333.34', $schedule->amount(1)->toDecimal());
        $this->assertSame('333.33', $schedule->amount(2)->toDecimal());
        $this->assertSame('333.33', $schedule->amount(3)->toDecimal());
        $this->assertSame('666.66', $schedule->remainingFrom(2)->toDecimal());
    }

    public function test_first_on_purchase_day_then_each_following_statement(): void
    {
        // Kesim 15'i: 20 Mart alışverişi 15 Nisan ekstresine girer.
        $schedule = $this->schedule('600.00', 3, '2026-03-20', '2026-04-15');

        $this->assertSame('2026-03-20', $schedule->date(1)->toDateString());
        $this->assertSame('2026-05-15', $schedule->date(2)->toDateString());
        $this->assertSame('2026-06-15', $schedule->date(3)->toDateString());
    }

    public function test_without_statement_day_uses_monthly_anniversaries_without_drift(): void
    {
        $schedule = $this->schedule('400.00', 4, '2026-01-31', null);

        $this->assertSame(
            ['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30'],
            array_map(fn ($i) => $schedule->date($i)->toDateString(), [1, 2, 3, 4]),
        );
    }

    /** @return array<string, array{string, int}> */
    public static function invalid(): array
    {
        return [
            'tek taksit' => ['100.00', 1],
            '37 taksit' => ['100.00', 37],
            'sıfır tutar' => ['0.00', 2],
            'taksitten az kuruş' => ['0.01', 2],
        ];
    }

    #[DataProvider('invalid')]
    public function test_rejects_invalid_plans(string $total, int $count): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->schedule($total, $count);
    }

    public function test_rejects_out_of_range_installment(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->schedule('100.00', 2)->amount(3);
    }
}
