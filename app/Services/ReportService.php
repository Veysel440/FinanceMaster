<?php

namespace App\Services;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Interface\ReportRepositoryInterface;
use App\Support\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class ReportService
{
    public function __construct(
        protected ReportRepositoryInterface $reportRepository
    ) {}

    /** Raporlar kullanıcının seçtiği para biriminde; diğer birimlerdeki hesaplar ayrı görünür. */
    public function currency(): string
    {
        return (string) Auth::user()->currency;
    }

    /** @return array{income: Money, expense: Money, balance: Money} */
    public function getSummary(string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        return $this->reportRepository->getSummary(Auth::id(), $this->currency(), $period, $startDate, $endDate);
    }

    /** @return array{labels: list<string>, data: list<float>, amounts: list<string>, currency: string} */
    public function getCategoryBreakdown(string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        $data = $this->reportRepository->getCategoryBreakdown(Auth::id(), $this->currency(), $period, $startDate, $endDate);

        return [
            'labels' => array_column($data, 'category'),
            'data' => $this->units(array_column($data, 'total')),
            'amounts' => $this->decimals(array_column($data, 'total')),
            'currency' => $this->currency(),
        ];
    }

    /**
     * "2026-12" ayının günlük giderleri; ay verilmezse bu ay.
     *
     * @return array{month: string, days: array<string, float>, amounts: array<string, string>, currency: string} days ve amounts: tarih (YYYY-MM-DD) → gider toplamı, yalnızca hareketli günler.
     */
    public function getDailyExpenses(?string $month = null): array
    {
        $start = $month ? Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth() : BusinessDate::today()->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $days = $this->reportRepository->getDailyExpenses(Auth::id(), $this->currency(), $start->toDateString(), $end->toDateString());

        return [
            'month' => $start->format('Y-m'),
            'days' => $this->units($days),
            'amounts' => $this->decimals($days),
            'currency' => $this->currency(),
        ];
    }

    /** @return array{labels: list<string>, income: list<float>, expense: list<float>, income_amounts: list<string>, expense_amounts: list<string>, currency: string} Aylık (YYYY-MM) gelir ve gider. */
    public function getTrendData(string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        $data = $this->reportRepository->getTrendData(Auth::id(), $this->currency(), $period, $startDate, $endDate);

        return [
            'labels' => $data['labels'],
            'income' => $this->units($data['income']),
            'expense' => $this->units($data['expense']),
            'income_amounts' => $this->decimals($data['income']),
            'expense_amounts' => $this->decimals($data['expense']),
            'currency' => $this->currency(),
        ];
    }

    /**
     * v1'in eski sayı alanları: yalnızca grafik çizimi için, toplanmamalı.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, int>  $minor
     * @return array<TKey, float>
     */
    private function units(array $minor): array
    {
        return array_map(fn (int $m) => $m / 100, $minor);
    }

    /**
     * Kesin ondalık metinler ("1250.50").
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, int>  $minor
     * @return array<TKey, string>
     */
    private function decimals(array $minor): array
    {
        $unit = Currency::from($this->currency());

        return array_map(fn (int $m) => Money::ofMinor($m, $unit)->toDecimal(), $minor);
    }
}
