<?php

namespace App\Services;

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

    /** @return array{labels: list<string>, data: list<float>} */
    public function getCategoryBreakdown(string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        $data = $this->reportRepository->getCategoryBreakdown(Auth::id(), $this->currency(), $period, $startDate, $endDate);

        return [
            'labels' => array_column($data, 'category'),
            'data' => array_column($data, 'total'),
        ];
    }

    /**
     * "2026-12" ayının günlük giderleri; ay verilmezse bu ay.
     *
     * @return array{month: string, days: array<string, float>} days: tarih (YYYY-MM-DD) → gider toplamı, yalnızca hareketli günler.
     */
    public function getDailyExpenses(?string $month = null): array
    {
        $start = $month ? Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth() : BusinessDate::today()->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return [
            'month' => $start->format('Y-m'),
            'days' => $this->reportRepository->getDailyExpenses(Auth::id(), $this->currency(), $start->toDateString(), $end->toDateString()),
        ];
    }

    /** @return array{labels: list<string>, income: list<float>, expense: list<float>} Aylık (YYYY-MM) gelir ve gider. */
    public function getTrendData(string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        return $this->reportRepository->getTrendData(Auth::id(), $this->currency(), $period, $startDate, $endDate);
    }
}
