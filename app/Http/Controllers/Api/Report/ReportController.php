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
            $request->input('period', 'monthly'),
            $request->input('start_date'),
            $request->input('end_date')
        );

        return response()->json([
            'data' => new ReportSummaryResource($data),
        ]);
    }

    /**
     * Kategoriye göre gider dağılımı (büyükten küçüğe).
     *
     * @response array{data: array{labels: list<string>, data: list<float>}}
     */
    public function categoryBreakdown(ReportFilterRequest $request): JsonResponse
    {
        $data = $this->reportService->getCategoryBreakdown(
            $request->input('period', 'monthly'),
            $request->input('start_date'),
            $request->input('end_date')
        );

        return response()->json(['data' => $data]);
    }

    /**
     * Bir ayın günlük gider toplamları; yalnızca hareketli günler, anahtar YYYY-MM-DD.
     *
     * @response array{data: array{month: string, days: array<string, float>}}
     */
    public function daily(ReportFilterRequest $request): JsonResponse
    {
        $data = $this->reportService->getDailyExpenses($request->input('month'));

        return response()->json(['data' => $data]);
    }

    public function trend(ReportFilterRequest $request): JsonResponse
    {
        $data = $this->reportService->getTrendData(
            $request->input('period', 'monthly'),
            $request->input('start_date'),
            $request->input('end_date')
        );

        return response()->json(['data' => $data]);
    }
}
