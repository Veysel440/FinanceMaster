<?php

namespace App\Http\Controllers\Api\Stock;

use App\Domain\Rent\RentTax;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StockMathRequest;
use App\Http\Resources\Planning\Money;
use App\Http\Resources\Stock\StockMathResource;
use App\Http\Resources\Stock\StockStartResource;
use App\Services\Stocks\StockStart;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Borsa hesaplayıcıları, "Başlamadan önce" ve temettü beyan sınırı (ADR 0097, 0098). Bölüm kapalıysa 404. */
class StockToolController extends Controller
{
    /** Kullanıcının TL kayıtlarından üç bilgi. Puan ve tavsiye yoktur. */
    public function start(Request $request, StockStart $start): JsonResponse
    {
        abort_unless(config('stocks.enabled'), 404);

        return response()->json(['data' => new StockStartResource($start->for((int) $request->user()->id, BusinessDate::today()->startOfDay()))]);
    }

    /** Yalnızca gönderilen sayılarla hesaplar, kaydetmez. Yanıtta istenen hesaplayıcının bölümü dolar. */
    public function calc(StockMathRequest $request): JsonResponse
    {
        return response()->json(['data' => new StockMathResource(['kind' => (string) $request->validated('kind'), 'numbers' => array_values($request->numbers())])]);
    }

    /** Temettünün yarısı (`limit`) bu tutarı aşarsa beyanname gerekir; başka geliri olmayan için brüt karşılığı `gross`. */
    public function dividendLimits(): JsonResponse
    {
        abort_unless(config('stocks.enabled'), 404);

        return response()->json(['data' => array_map(fn (int $year) => [
            'year' => $year,
            'limit' => Money::decimal(RentTax::secondBracket($year), 'TRY'),
            'gross' => Money::decimal(RentTax::secondBracket($year) * 2, 'TRY'),
        ], RentTax::years())]);
    }
}
