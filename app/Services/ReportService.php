<?php

namespace App\Services;

use App\Interface\ReportRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class ReportService
{
    public function __construct(
        protected ReportRepositoryInterface $reportRepository
    ) {}

    public function getSummary(string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        return $this->reportRepository->getSummary(Auth::id(), $period, $startDate, $endDate);
    }

    public function getCategoryBreakdown(string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        $data = $this->reportRepository->getCategoryBreakdown(Auth::id(), $period, $startDate, $endDate);
        return [
            'labels' => array_column($data, 'category'),
            'data'   => array_column($data, 'total'),
        ];
    }

    /** "2026-12" ayının günlük giderleri; ay verilmezse bu ay. */
    public function getDailyExpenses(?string $month = null): array
    {
        $start = $month ? Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth() : now()->startOfMonth();
        $end   = $start->copy()->endOfMonth();

        return [
            'month' => $start->format('Y-m'),
            'days'  => $this->reportRepository->getDailyExpenses(Auth::id(), $start->toDateString(), $end->toDateString()),
        ];
    }

    public function getTrendData(string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        return $this->reportRepository->getTrendData(Auth::id(), $period, $startDate, $endDate);
    }
}
