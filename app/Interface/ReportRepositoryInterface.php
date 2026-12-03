<?php

namespace App\Interface;

interface ReportRepositoryInterface
{
    public function getSummary(int $userId, string $period, ?string $startDate = null, ?string $endDate = null): array;

    public function getCategoryBreakdown(int $userId, string $period, ?string $startDate = null, ?string $endDate = null): array;

    /** Ayın her günü için gider toplamı: ['2026-12-01' => 450.0, ...] (yalnızca hareketli günler). */
    public function getDailyExpenses(int $userId, string $startDate, string $endDate): array;

    public function getTrendData(int $userId, string $period, ?string $startDate = null, ?string $endDate = null): array;
}
