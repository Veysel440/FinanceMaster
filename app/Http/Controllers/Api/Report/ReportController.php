<?php

namespace App\Http\Controllers\Api\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\ReportFilterRequest;
use App\Http\Resources\Report\ReportSummaryResource;
use App\Services\ReportService;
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
