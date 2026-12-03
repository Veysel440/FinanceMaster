<?php

namespace App\Interface;

use App\Domain\Money\Money;

/**
 * Raporlar yalnızca verilen para birimindeki işlemleri toplar: kur bilinmeden
 * TRY ile USD toplanamaz. Transferler gelir/gider olmadığı için hiç girmez.
 */
interface ReportRepositoryInterface
{
    /** @return array{income: Money, expense: Money, balance: Money} */
    public function getSummary(int $userId, string $currency, string $period, ?string $startDate = null, ?string $endDate = null): array;

    /** @return list<array{category: string, total: float}> */
    public function getCategoryBreakdown(int $userId, string $currency, string $period, ?string $startDate = null, ?string $endDate = null): array;

    /** @return array<string, float> Ayın her günü için gider toplamı: ['2026-12-01' => 450.0, ...] (yalnızca hareketli günler). */
    public function getDailyExpenses(int $userId, string $currency, string $startDate, string $endDate): array;

    /** @return array{labels: list<string>, income: list<float>, expense: list<float>} */
    public function getTrendData(int $userId, string $currency, string $period, ?string $startDate = null, ?string $endDate = null): array;
}
