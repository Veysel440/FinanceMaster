<?php

namespace Tests\Unit;

use App\Http\Support\AmountInput;
use App\View\MoneyInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AmountInputTest extends TestCase
{
    /** @return array<string, array{mixed, mixed}> */
    public static function inputs(): array
    {
        return [
            'tam' => ['1250', '1250'],
            'tr ondalık' => ['1250,5', '1250.5'],
            'tr binlik ve ondalık' => ['1.234.567,89', '1234567.89'],
            'en binlik ve ondalık' => ['1,234,567.89', '1234567.89'],
            'nokta ondalık' => ['12.34', '12.34'],
            'üç basamak binliktir (nokta)' => ['1.234', '1234'],
            'üç basamak binliktir (virgül)' => ['1,234', '1234'],
            'para işareti ve boşluk' => ['₺ 1.250,00', '1250.00'],
            'TL yazısı' => ['250 TL', '250'],
            'bölünmez boşluk' => ["1\u{00A0}250,75", '1250.75'],
            'eksi' => ['-1.500,25', '-1500.25'],
            'unicode eksi' => ["\u{2212}42,5", '-42.5'],
            'artı' => ['+10', '10'],
            'baştaki virgül' => [',5', '0.5'],
            'sondaki ayraç' => ['12,', '12'],
            'tutarsız grup kalır' => ['12.34.56', '12.34.56'],
            'dört ondalık kalır' => ['1,2345', '1,2345'],
            'karışık ayraç sırası kalır' => ['1.234.56,7', '1.234.56,7'],
            'harf kalır' => ['12a', '12a'],
            'üstel yazım kalır' => ['1e5', '1e5'],
            'boş' => ['', ''],
            'yalnız işaret boşalır' => ['₺', ''],
            'dizi olduğu gibi' => [['1'], ['1']],
            'null olduğu gibi' => [null, null],
        ];
    }

    #[DataProvider('inputs')]
    public function test_normalize(mixed $input, mixed $expected): void
    {
        $this->assertSame($expected, AmountInput::normalize($input));
    }

    public function test_edit_values_round_trip_exactly(): void
    {
        foreach ([0, 5, -5, 125000, -99999999999, 123456789012, PHP_INT_MAX, PHP_INT_MIN] as $minor) {
            foreach (['tr', 'en'] as $locale) {
                $text = MoneyInput::value($minor, $locale);
                $this->assertMatchesRegularExpression('/^-?\d+[.,]\d{2}$/', $text);
                // Formdaki değer geri okunduğunda aynı tutar: yalnızca ondalık ayracı değişir.
                $this->assertSame(str_replace(',', '.', $text), AmountInput::normalize($text));
            }
        }
        $this->assertSame('1250,00', MoneyInput::value(125000, 'tr'));
        $this->assertSame('-0.05', MoneyInput::value(-5, 'en'));
        $this->assertSame('-92233720368547758,08', MoneyInput::value(PHP_INT_MIN, 'tr'));
    }
}
