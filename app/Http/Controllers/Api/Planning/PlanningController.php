<?php

namespace App\Http\Controllers\Api\Planning;

use App\Http\Controllers\Controller;
use App\Http\Requests\Planning\CalendarRequest;
use App\Http\Requests\Planning\ForecastRequest;
use App\Http\Resources\Planning\CalendarResource;
use App\Http\Resources\Planning\ForecastResource;
use App\Services\Cards\CashLine;
use App\Services\Planning\FinancialCalendar;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/** Planlama: finans takvimi ve nakit akışı tahmini. Yalnızca okur. */
class PlanningController extends Controller
{
    /**
     * Ayın her günü için gerçekleşen gelir/gider toplamları, tekrarlayan
     * kuralların planlanan tekrarları ve hedef son tarihleri.
     */
    public function calendar(CalendarRequest $request, FinancialCalendar $calendar): JsonResponse
    {
        $month = $request->filled('month')
            ? CarbonImmutable::createFromFormat('!Y-m', (string) $request->input('month'))
            : BusinessDate::today();

        return response()->json([
            'data' => new CalendarResource($calendar->month($request->user()->id, $month)),
        ]);
    }

    /**
     * Önümüzdeki `days` gün için para birimi başına bakiye tahmini: planlanan
     * gelir/giderler (tekrarlayan kurallar) ve son 3 aydan çıkarılan günlük
     * değişken harcama. Düzensiz gelirler tahmine girmez. Kart borcu ve karttan
     * yapılan ödemeler ekstrenin son ödeme gününde düşer.
     */
    public function forecast(ForecastRequest $request, CashLine $line): JsonResponse
    {
        $days = $request->integer('days', 30);

        return response()->json([
            'data' => ForecastResource::collection($line->forecasts($request->user()->id, $days, BusinessDate::today())),
            'meta' => ['days' => $days],
        ]);
    }
}
