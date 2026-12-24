<?php

namespace App\Http\Controllers\Api\Planning;

use App\Actions\Planning\SaveSpendingPlanSettings;
use App\Domain\Money\Currency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Planning\UpdateSpendingPlanRequest;
use App\Http\Resources\Planning\SpendingPlanResource;
use App\Services\Planning\SpendingPlan;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Harcama planı (ADR 0059). */
class SpendingPlanController extends Controller
{
    public function __construct(private SpendingPlan $plan) {}

    /**
     * Sonraki gelire kadar harcanabilecek tutar. `status` `needs_period` ise
     * gelir günü bilinmiyor: `PUT /spending-plan/settings` ile süre seçilmeli.
     * Rakamlar tahmindir; planlanan ödemeler henüz gerçekleşmemiştir.
     */
    public function show(Request $request): JsonResponse
    {
        /** @var array{currency?: string} $input */
        $input = $request->validate([
            /** Verilmezse kullanıcının ana para birimi. */
            'currency' => ['nullable', 'string', Rule::in(Currency::codes())],
        ]);

        return $this->respond($request, $input['currency'] ?? (string) ($request->user()->currency ?: 'TRY'));
    }

    /** Plan tercihlerini değiştirir ve yeni planı döner. Gönderilmeyen alan değişmez. */
    public function update(UpdateSpendingPlanRequest $request, SaveSpendingPlanSettings $save): JsonResponse
    {
        $save->handle((int) $request->user()->id, $request->validated());

        return $this->respond($request, (string) $request->validated('currency'));
    }

    private function respond(Request $request, string $currency): JsonResponse
    {
        return response()->json(['data' => new SpendingPlanResource($this->plan->for((int) $request->user()->id, $currency, BusinessDate::today()))]);
    }
}
