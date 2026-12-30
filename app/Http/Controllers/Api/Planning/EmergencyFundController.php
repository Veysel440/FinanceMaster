<?php

namespace App\Http\Controllers\Api\Planning;

use App\Actions\Planning\CreateEmergencyFundGoal;
use App\Actions\Planning\SaveEmergencyFundSettings;
use App\Domain\Money\Currency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Planning\UpdateEmergencyFundRequest;
use App\Http\Resources\Goal\GoalResource;
use App\Http\Resources\Planning\EmergencyFundResource;
use App\Services\Planning\EmergencyFund;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Acil durum fonu (ADR 0060). */
class EmergencyFundController extends Controller
{
    public function __construct(private EmergencyFund $fund) {}

    /**
     * Fonun zorunlu giderleri kaç ay karşıladığı. `status` `needs_expense` ise
     * zorunlu gider bilinmiyor: kategoriler sınıflandırılmalı ya da
     * `monthly_expense` girilmeli; o zamana kadar `figures` null'dır.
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

    /** Fon tercihlerini değiştirir ve yeni durumu döner. Gönderilmeyen alan değişmez. */
    public function update(UpdateEmergencyFundRequest $request, SaveEmergencyFundSettings $save): JsonResponse
    {
        $save->handle((int) $request->user()->id, $request->validated());

        return $this->respond($request, (string) $request->validated('currency'));
    }

    /**
     * Fonun hedef tutarı için bağlı bir birikim hedefi açar; para taşınmaz. Yalnızca
     * ana para biriminde. Fon tamamsa ya da bağlı hedef varsa 409 döner.
     */
    public function goal(Request $request, CreateEmergencyFundGoal $create): JsonResponse
    {
        return response()->json(['message' => __('goals.toast.created'), 'data' => new GoalResource($create->handle($request->user()))], 201);
    }

    private function respond(Request $request, string $currency): JsonResponse
    {
        return response()->json(['data' => new EmergencyFundResource($this->fund->for((int) $request->user()->id, $currency, BusinessDate::today()))]);
    }
}
