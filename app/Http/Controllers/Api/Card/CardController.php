<?php

namespace App\Http\Controllers\Api\Card;

use App\Actions\Installments\SaveInstallmentPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Card\StoreInstallmentPlanRequest;
use App\Http\Resources\Card\CardOverviewResource;
use App\Http\Resources\Card\InstallmentPlanResource;
use App\Models\InstallmentPlan;
use App\Services\Cards\CardOverview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kredi kartları ve taksitli alışverişler (ADR 0018). Taksitler her gün
 * zamanlayıcıyla (`finance:post-installments`) gider olarak yazılır.
 */
class CardController extends Controller
{
    /**
     * Kartların özeti ve önümüzdeki 12 ayın taksit yükü (para birimine göre toplam).
     *
     * @response array{data: array{cards: list<CardOverviewResource>, schedule: list<array{month: string, currency: 'TRY'|'USD'|'EUR', amount_minor: int}>}}
     */
    public function overview(Request $request, CardOverview $overview): JsonResponse
    {
        $result = $overview->forUser($request->user()->id);

        return response()->json(['data' => [
            'cards' => CardOverviewResource::collection($result['cards']),
            'schedule' => $result['schedule'],
        ]]);
    }

    /** Taksitli alışverişler: etkinler önce, sıradaki taksite göre. */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'account_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in([InstallmentPlan::ACTIVE, InstallmentPlan::COMPLETED, InstallmentPlan::CANCELLED])],
        ]);

        $plans = InstallmentPlan::with('account', 'category')
            ->where('user_id', $request->user()->id)
            ->when($validated['account_id'] ?? null, fn ($q, $id) => $q->where('account_id', $id))
            ->when($validated['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderByRaw("status <> 'active'")
            ->orderByRaw('next_charge_on IS NULL')
            ->orderBy('next_charge_on')
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        return response()->json(['data' => InstallmentPlanResource::collection($plans)]);
    }

    /** Alışveriş günü geldiyse 1. taksit (ve vadesi geçenler) hemen yazılır. */
    public function store(StoreInstallmentPlanRequest $request, SaveInstallmentPlan $save): JsonResponse
    {
        $plan = $save->create($request->user()->id, $request->validated());

        return response()->json([
            'message' => __('Taksitli alışveriş eklendi.'),
            'data' => new InstallmentPlanResource($plan->load('account', 'category')),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $plan = $this->find($id);
        if (! $plan) {
            return $this->notFound('Taksitli alışveriş bulunamadı.');
        }

        return response()->json(['data' => new InstallmentPlanResource($plan->load('account', 'category'))]);
    }

    /** Erken kapama: kalan taksitlerin hepsi bugün yazılır. */
    public function close(int $id, SaveInstallmentPlan $save): JsonResponse
    {
        $plan = $this->find($id);
        if (! $plan) {
            return $this->notFound('Taksitli alışveriş bulunamadı.');
        }

        $plan = $save->close($plan);

        return response()->json([
            'message' => __('Kalan taksitler kapatıldı.'),
            'data' => new InstallmentPlanResource($plan->load('account', 'category')),
        ]);
    }

    /** İptal ya da iade: kalan taksitler yazılmaz; yazılmış olanlar yerinde kalır. */
    public function cancel(int $id, SaveInstallmentPlan $save): JsonResponse
    {
        $plan = $this->find($id);
        if (! $plan) {
            return $this->notFound('Taksitli alışveriş bulunamadı.');
        }

        $plan = $save->cancel($plan);

        return response()->json([
            'message' => __('Kalan taksitler iptal edildi.'),
            'data' => new InstallmentPlanResource($plan->load('account', 'category')),
        ]);
    }

    /** Yanlış girilen alışveriş: plan ve yazılmış taksit işlemleri silinir. */
    public function destroy(int $id, SaveInstallmentPlan $save): JsonResponse
    {
        $plan = $this->find($id);
        if (! $plan) {
            return $this->notFound('Taksitli alışveriş bulunamadı.');
        }

        $save->delete($plan);

        return response()->json(['message' => __('Taksitli alışveriş silindi.')]);
    }

    /** Başkasına ait plan da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?InstallmentPlan
    {
        return InstallmentPlan::whereKey($id)->where('user_id', auth()->id())->first();
    }
}
