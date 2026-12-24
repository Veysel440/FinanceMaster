<?php

namespace App\Http\Controllers\Api\Health;

use App\Http\Controllers\Controller;
use App\Http\Resources\Health\FinancialHealthResource;
use App\Http\Resources\Health\HealthSnapshotResource;
use App\Services\Health\FinancialHealth;
use App\Services\Health\HealthHistory;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Finansal sağlık (ADR 0061). */
class FinancialHealthController extends Controller
{
    public function __construct(private HealthHistory $history) {}

    /**
     * Ana para birimindeki puan. Uygulama içi bir özettir; resmî kredi notu ya
     * da finansal tavsiye değildir. Hesaplanamayan bileşenin `score` alanı
     * null'dır; veri kapsamı yetersizse toplam `score` da null'dır.
     */
    public function show(Request $request, FinancialHealth $health): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $currency = (string) ($request->user()->currency ?: 'TRY');
        $today = BusinessDate::today();
        $h = $health->for($userId, $currency, $today);

        return response()->json(['data' => new FinancialHealthResource([...$h, 'changes' => HealthHistory::changes($this->history->for($userId, $currency, $today), $h['score'], $today)])]);
    }

    /** Aylık kayıtlar, eskiden yeniye, en çok 24 ay. Kayıt tutulmaya başlamadan önceki aylar yoktur. */
    public function history(Request $request): AnonymousResourceCollection
    {
        return HealthSnapshotResource::collection($this->history->for((int) $request->user()->id, (string) ($request->user()->currency ?: 'TRY'), BusinessDate::today()));
    }
}
