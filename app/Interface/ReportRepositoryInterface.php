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

    /** @return list<array{category: string, total: int}> Toplamlar alt birimde (kuruş). */
    public function getCategoryBreakdown(int $userId, string $currency, string $period, ?string $startDate = null, ?string $endDate = null): array;

    /** @return array<string, int> Ayın her günü için gider toplamı, kuruş: ['2026-12-01' => 45000, ...] (yalnızca hareketli günler). */
    public function getDailyExpenses(int $userId, string $currency, string $startDate, string $endDate): array;

    /** @return array{labels: list<string>, income: list<int>, expense: list<int>} Kuruş. */
    public function getTrendData(int $userId, string $currency, string $period, ?string $startDate = null, ?string $endDate = null): array;
}
