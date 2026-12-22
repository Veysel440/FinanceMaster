<?php

namespace App\Http\Controllers\Api\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\YearReviewRequest;
use App\Http\Resources\Report\YearReviewResource;
use App\Services\Insights\YearReview;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;

class YearReviewController extends Controller
{
    /**
     * Bir yılın özeti (ADR 0056), tek para biriminde. Süren yıl bugüne kadardır ve geçen yılın
     * aynı günleriyle kıyaslanır.
     */
    public function __invoke(YearReviewRequest $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today();
        $year = $request->integer('year', $today->year);
        $currency = (string) $request->input('currency', $request->user()->currency);

        return response()->json([
            'data' => new YearReviewResource(YearReview::build($userId, $currency, $year, $today), $currency),
            'meta' => [
                'year' => $year,
                'currency' => $currency,
                /** @var list<int> Kaydı olan yıllar. */
                'years' => YearReview::years($userId, $today),
            ],
        ]);
    }
}
