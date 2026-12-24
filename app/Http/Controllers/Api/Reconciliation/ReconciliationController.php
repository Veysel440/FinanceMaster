<?php

namespace App\Http\Controllers\Api\Reconciliation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reconciliation\CompleteReconciliationRequest;
use App\Http\Requests\Reconciliation\StartReconciliationRequest;
use App\Http\Resources\Reconciliation\ReconciliationResource;
use App\Http\Resources\Reconciliation\ReconciliationStateResource;
use App\Models\Account;
use App\Models\Reconciliation;
use App\Services\Reconciliation\Reconciliations;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Banka hesap mutabakatı (ADR 0037): bankadaki bakiye kayıtlarla
 * karşılaştırılır. Arşivlenmiş hesapta 404.
 */
class ReconciliationController extends Controller
{
    public function __construct(private Reconciliations $reconciliations) {}

    /** Hesabın mutabakat durumu: süren karşılaştırma, fark, olası nedenleri ve son mutabakattan sonraki sapma. */
    public function show(int $account): JsonResponse
    {
        $model = $this->find($account);
        if (! $model) {
            return $this->notFound('Hesap bulunamadı.');
        }
        Gate::authorize('view', $model);

        return response()->json(['data' => $this->state($model)]);
    }

    /** Tamamlanmış mutabakatlar, yeniden eskiye. */
    public function history(int $account): JsonResponse
    {
        $model = $this->find($account);
        if (! $model) {
            return $this->notFound('Hesap bulunamadı.');
        }
        Gate::authorize('view', $model);

        $rows = Reconciliation::with('account')->where('account_id', $model->id)->whereNotNull('completed_at')
            ->orderByDesc('statement_on')->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => ReconciliationResource::collection($rows),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    /**
     * Bankadaki bakiyeyi kaydeder. Kayıtlarla aynıysa mutabakat hemen tamamlanır
     * (`open` null döner); değilse sürer. Süren mutabakat varsa bakiyesi ve günü
     * değişir, ikincisi açılmaz.
     */
    public function start(StartReconciliationRequest $request, int $account): JsonResponse
    {
        $model = $this->find($account);
        if (! $model) {
            return $this->notFound('Hesap bulunamadı.');
        }
        Gate::authorize('update', $model);

        $result = $this->reconciliations->start($model, (string) $request->validated('statement_on'), $request->signedMinor($model));

        return response()->json([
            'message' => $result->completed_at !== null ? __('Bakiyeler tutuyor, mutabakat tamamlandı.') : __('Bakiyeler tutmuyor.'),
            'data' => $this->state($model),
        ]);
    }

    /**
     * Süren mutabakatı tamamlar. Bekleyen hareketlerden sonra kalan fark için
     * `record` gelir/gider yazar, `opening` açılış bakiyesini düzeltir. Fark
     * kapanmadıysa ya da kayıtlar o sırada değiştiyse 422 (`errors.form`).
     * Aynı isteğin tekrarına karşı `Idempotency-Key` desteklenir.
     */
    public function complete(CompleteReconciliationRequest $request, int $account): JsonResponse
    {
        $model = $this->find($account);
        if (! $model) {
            return $this->notFound('Hesap bulunamadı.');
        }
        Gate::authorize('update', $model);

        $this->reconciliations->complete($model, $request->pending(), $request->fix(), $request->seenGap());

        return response()->json([
            'message' => __('Mutabakat tamamlandı.'),
            'data' => $this->state($model->refresh()),
        ]);
    }

    /**
     * Süren mutabakattan vazgeçer ya da hesabın son mutabakatını geri alır; daha
     * eskisi 404. Hareketlere ve yazılmış düzeltmeye dokunulmaz.
     */
    public function destroy(int $account, int $reconciliation): JsonResponse
    {
        $model = $this->find($account);
        if (! $model) {
            return $this->notFound('Hesap bulunamadı.');
        }
        Gate::authorize('update', $model);

        if (! $this->reconciliations->remove($model, $reconciliation)) {
            return $this->notFound('Mutabakat bulunamadı.');
        }

        return response()->json([
            'message' => __('Mutabakat silindi.'),
            'data' => $this->state($model),
        ]);
    }

    private function state(Account $account): ReconciliationStateResource
    {
        return new ReconciliationStateResource($this->reconciliations->state($account), $account);
    }

    private function find(int $id): ?Account
    {
        return Account::whereKey($id)->where('user_id', auth()->id())->active()->first();
    }
}
