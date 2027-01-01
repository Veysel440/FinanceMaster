<?php

namespace Tests\Unit\Deposit;

use App\Domain\Deposit\DepositRules;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Vadeli hesap (ADR 0095): getiri, yasal kesinti ve güvence sınırı. */
class DepositRulesTest extends TestCase
{
    public function test_interest_and_tax_are_rounded_separately_to_the_cent(): void
    {
        // 100.000 × %42,5 × 32 ÷ 365 = 3.726,027…; verginin yarım kuruşu yukarı.
        $this->assertSame(['gross' => 372_603, 'tax' => 65_206, 'net' => 307_397], DepositRules::earnings(10_000_000, 4250, 32, 1750));
        $this->assertSame(['gross' => 0, 'tax' => 0, 'net' => 0], DepositRules::earnings(10_000_000, 0, 32, 1750));
        // Çarpım 64 bite sığmasa da sonuç tamdır.
        $this->assertSame(199_999_999_998_000, DepositRules::earnings(9_999_999_999_900, 20_000, 3650, 0)['gross']);
    }

    #[DataProvider('terms')]
    public function test_the_legal_rate_follows_the_term_and_the_opening_date(string $currency, string $opened, string $matures, ?int $rate): void
    {
        $this->assertSame($rate, DepositRules::legalTax($currency, CarbonImmutable::parse($opened), CarbonImmutable::parse($matures)));
    }

    /** @return array<string, array{string, string, string, int|null}> */
    public static function terms(): array
    {
        return [
            'altı ay dâhil' => ['TRY', '2026-08-31', '2027-02-28', 1750],
            'altı aydan bir gün uzun' => ['TRY', '2026-08-31', '2027-03-01', 1500],
            'bir yıl dâhil' => ['TRY', '2026-01-15', '2027-01-15', 1500],
            'bir yıldan uzun' => ['TRY', '2026-01-15', '2027-01-16', 1000],
            'kararın ilk günü' => ['TRY', '2025-07-09', '2025-08-09', 1750],
            'karardan önce' => ['TRY', '2025-07-08', '2025-08-09', null],
            'döviz' => ['USD', '2026-12-01', '2027-06-01', 2500],
            'eski döviz' => ['EUR', '2023-06-27', '2023-07-27', null],
        ];
    }

    public function test_an_unpublished_year_uses_the_last_known_limit_and_says_so(): void
    {
        $this->assertSame(['year' => 2026, 'limit' => 120_000_000], DepositRules::guarantee(2026));
        $this->assertSame(['year' => 2027, 'limit' => 160_000_000], DepositRules::guarantee(2027));
        $this->assertSame(['year' => 2027, 'limit' => 160_000_000], DepositRules::guarantee(2029));
    }
}
