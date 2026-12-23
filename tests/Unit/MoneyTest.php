<?php

namespace Tests\Unit;

use App\Domain\Money\Currency;
use App\Domain\Money\CurrencyMismatch;
use App\Domain\Money\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /** @return array<string, array{0: int|float|string, 1: int}> */
    public static function parsable(): array
    {
        return [
            'tam sayı' => [1250, 125000],
            'metin tam' => ['1250', 125000],
            'bir basamak' => ['1250.5', 125050],
            'iki basamak' => ['1250.05', 125005],
            'json sayısı' => [150.5, 15050],
            'negatif' => ['-12.30', -1230],
            'sıfır' => ['0', 0],
            'boşluklu' => [' 9.99 ', 999],
            'artı işaretli' => ['+5', 500],
            'tam kısmı yazılmamış' => ['-.5', -50],
            'ondalığı yazılmamış' => ['5.', 500],
        ];
    }

    #[DataProvider('parsable')]
    public function test_parses_decimal_amounts_without_floating_point(int|float|string $input, int $minor): void
    {
        $this->assertSame($minor, Money::of($input, Currency::TRY)->minor);
    }

    /** @return array<string, array{0: string}> */
    public static function unparsable(): array
    {
        return [
            'üç basamak' => ['10.005'],
            'virgül' => ['10,50'],
            'harf' => ['abc'],
            'boş' => [''],
            'yalnızca nokta' => ['.'],
            'yalnızca işaret' => ['-'],
            'bilimsel' => ['1e3'],
        ];
    }

    #[DataProvider('unparsable')]
    public function test_rejects_ambiguous_amounts_instead_of_rounding(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::of($input, Currency::TRY);
    }

    public function test_point_one_plus_point_two_is_exactly_point_three(): void
    {
        $sum = Money::of('0.1', Currency::TRY)->plus(Money::of('0.2', Currency::TRY));

        $this->assertTrue($sum->equals(Money::of('0.3', Currency::TRY)));
        $this->assertSame('0.30', $sum->toDecimal());
    }

    public function test_formats_as_lossless_decimal(): void
    {
        $this->assertSame('1250.50', Money::ofMinor(125050, Currency::TRY)->toDecimal());
        $this->assertSame('-0.05', Money::ofMinor(-5, Currency::TRY)->toDecimal());
        $this->assertSame('0.00', Money::zero(Currency::USD)->toDecimal());
    }

    public function test_different_currencies_cannot_be_combined(): void
    {
        $this->expectException(CurrencyMismatch::class);
        Money::of(10, Currency::TRY)->plus(Money::of(10, Currency::USD));
    }

    public function test_different_currencies_cannot_be_compared(): void
    {
        $this->expectException(CurrencyMismatch::class);
        Money::of(10, Currency::TRY)->compare(Money::of(10, Currency::EUR));
    }

    public function test_percent_is_floored_so_a_threshold_is_not_reached_early(): void
    {
        $limit = Money::of('300', Currency::TRY);

        // 239.99 / 300 = %79.996… → "79.99", %80 eşiği henüz geçilmedi.
        $this->assertSame('79.99', Money::of('239.99', Currency::TRY)->percentOf($limit));
        $this->assertSame('80.00', Money::of('240', Currency::TRY)->percentOf($limit));
        $this->assertSame('150.00', Money::of('450', Currency::TRY)->percentOf($limit));
        $this->assertSame('0.00', Money::of('5', Currency::TRY)->percentOf(Money::zero(Currency::TRY)));
    }

    public function test_is_immutable(): void
    {
        $a = Money::of(10, Currency::TRY);
        $a->plus(Money::of(5, Currency::TRY));

        $this->assertSame(1000, $a->minor);
    }

    public function test_serializes_with_currency(): void
    {
        $this->assertSame('{"amount":"12.30","currency":"EUR"}', json_encode(Money::of('12.3', Currency::EUR)));
        $this->assertSame('12.30 EUR', (string) Money::of('12.3', Currency::EUR));
    }
}
