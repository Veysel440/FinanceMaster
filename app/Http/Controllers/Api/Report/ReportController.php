<?php

namespace App\Http\Controllers\Api\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\PeriodReportRequest;
use App\Http\Requests\Report\ReportFilterRequest;
use App\Http\Resources\Report\PeriodReportResource;
use App\Http\Resources\Report\ReportSummaryResource;
use App\Services\Insights\PeriodReport;
use App\Services\ReportService;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function __construct(
        protected ReportService $reportService
    ) {}

    public function summary(ReportFilterRequest $request): JsonResponse
    {
        $data = $this->reportService->getSummary(
            $request->input('period') ?? 'monthly',
            $request->input('start_date'),
            $request->input('end_date')
        );

        return response()->json([
            'data' => new ReportSummaryResource($data),
        ]);
    }

    /**
     * Dönem raporu: toplamlar, önceki eşit süreli dönemle kıyas, kategoriler ve son 12 ay.
     * Tek para birimindedir; birimler toplanmaz.
     */
    public function period(PeriodReportRequest $request): JsonResponse
    {
        $currency = (string) ($request->validated('currency') ?? ($request->user()->currency ?: 'TRY'));
        $period = (string) ($request->validated('period') ?? 'month');
        $window = $period === 'custom'
            ? PeriodReport::window('custom', BusinessDate::today(), $request->day('from'), $request->day('to'))
            : PeriodReport::window($period, BusinessDate::today());

        return response()->json([
            'data' => new PeriodReportResource([...PeriodReport::build((int) $request->user()->id, $currency, $window), 'window' => $window], $currency),
        ]);
    }

    /**
     * Kategoriye göre gider dağılımı (büyükten küçüğe). `amounts` kesin ondalık metindir;
     * `data` yalnızca grafik içindir, toplanmamalıdır.
     *
     * @response array{data: array{labels: list<string>, data: list<float>, amounts: list<string>, currency: 'TRY'|'USD'|'EUR'}}
     */
    public function categoryBreakdown(ReportFilterRequest $request): JsonResponse
    {
        $data = $this->reportService->getCategoryBreakdown(
            $request->input('period') ?? 'monthly',
            $request->input('start_date'),
            $request->input('end_date')
        );

        return response()->json(['data' => $data]);
    }

    /**
     * Bir ayın günlük gider toplamları; yalnızca hareketli günler, anahtar YYYY-MM-DD.
     * `amounts` kesin ondalık metindir; `days` yalnızca grafik içindir.
     *
     * @response array{data: array{month: string, days: array<string, float>, amounts: array<string, string>, currency: 'TRY'|'USD'|'EUR'}}
     */
    public function daily(ReportFilterRequest $request): JsonResponse
    {
        $data = $this->reportService->getDailyExpenses($request->input('month'));

        return response()->json(['data' => $data]);
    }

    /**
     * Aylık gelir ve gider (YYYY-MM). `income_amounts` ve `expense_amounts` kesin ondalık
     * metindir; `income` ve `expense` yalnızca grafik içindir.
     *
     * @response array{data: array{labels: list<string>, income: list<float>, expense: list<float>, income_amounts: list<string>, expense_amounts: list<string>, currency: 'TRY'|'USD'|'EUR'}}
     */
    public function trend(ReportFilterRequest $request): JsonResponse
    {
        $data = $this->reportService->getTrendData(
            $request->input('period') ?? 'monthly',
            $request->input('start_date'),
            $request->input('end_date')
        );

        return response()->json(['data' => $data]);
    }
}
