<?php

namespace App\Http\Controllers\Api\Market;

use App\Http\Controllers\Controller;
use App\Http\Resources\Market\MarketRateResource;
use App\Services\Market\MarketRates;
use Illuminate\Http\JsonResponse;

/** Altın ve döviz fiyatları (ADR 0034). Yalnızca okur; fiyatı zamanlayıcı yeniler. */
class MarketRateController extends Controller
{
    /** Son fiyatlar. Hiç alınmamış ya da kaynağın bıraktığı kalem listede yoktur; `stale` olan fiyat güncel değildir. */
    public function index(MarketRates $rates): JsonResponse
    {
        return response()->json(['data' => MarketRateResource::collection($rates->latest())]);
    }
}
