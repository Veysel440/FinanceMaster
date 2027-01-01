<?php

namespace App\Http\Controllers\Api\Circle;

use App\Http\Controllers\Controller;
use App\Http\Requests\Circle\MarkCircleRoundRequest;
use App\Http\Requests\Circle\SaveCircleRoundRequest;
use App\Http\Requests\Circle\SaveSavingsCircleRequest;
use App\Http\Resources\Circle\SavingsCircleResource;
use App\Models\SavingsCircle;
use App\Services\Circles\SavingsCircles;
use App\Support\BusinessDate;
use App\Support\SharedReads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Gün takibi: altın ve para günleri (ADR 0093, 0094). */
class SavingsCircleController extends Controller
{
    public function __construct(private SavingsCircles $circles) {}

    /** Günü en yakın (ya da geçmiş) olan önce; bitenler sonda. */
    public function index(Request $request): JsonResponse
    {
        ['open' => $open, 'finished' => $finished] = SavingsCircle::listOf((int) $request->user()->id);

        return SharedReads::block(fn () => response()->json(['data' => SavingsCircleResource::collection($open->concat($finished))]));
    }

    /** `Idempotency-Key` desteklenir. */
    public function store(SaveSavingsCircleRequest $request): JsonResponse
    {
        $circle = $this->circles->save((int) $request->user()->id, $request->circle(), $request->integer('rounds'), $request->turns());

        return response()->json(['message' => __('circle.toast.added'), 'data' => new SavingsCircleResource($circle)], 201);
    }

    /** İşaretlenmiş dönemler değişmez; düzeltme kalan dönemlere uygulanır. */
    public function update(SaveSavingsCircleRequest $request, int $circle): JsonResponse
    {
        $model = $this->find($circle);
        if (! $model) {
            return $this->notFound('Gün bulunamadı.');
        }
        Gate::authorize('update', $model);
        $this->circles->save($model->user_id, $request->circle(), $request->integer('rounds'), $request->turns(), $model);

        return response()->json(['message' => __('circle.toast.updated'), 'data' => new SavingsCircleResource($model->refresh())]);
    }

    /** Dönemin toplanma günü ve sırası gelen kişi. */
    public function round(SaveCircleRoundRequest $request, int $circle, int $number): JsonResponse
    {
        $model = $this->find($circle);
        $round = $model?->rounds->firstWhere('number', $number);
        if (! $model || ! $round) {
            return $this->notFound('Gün bulunamadı.');
        }
        Gate::authorize('update', $model);
        $round->update($request->validated());

        return response()->json(['message' => __('circle.toast.roundUpdated'), 'data' => new SavingsCircleResource($model)]);
    }

    /**
     * Dönemi verildi ya da alındı işaretler, istenirse karşılığını hesaba ya da portföye yazar; `done` false ise ikisini de geri alır.
     * Zaten işaretli dönemde hiçbir şey yazılmaz.
     */
    public function mark(MarkCircleRoundRequest $request, int $circle, int $number): JsonResponse
    {
        $model = $this->find($circle);
        if (! $model || ! $model->rounds->contains('number', $number)) {
            return $this->notFound('Gün bulunamadı.');
        }
        Gate::authorize('update', $model);
        $done = $request->boolean('done');
        if ($done) {
            $this->circles->mark($model, $number, BusinessDate::today()->startOfDay(), $request->validated('done_on'), $request->accountId(), $request->paidMinor(), $request->toPortfolio());
        } else {
            $this->circles->unmark($model, $number);
        }

        return response()->json(['message' => __($done ? 'circle.toast.marked' : 'circle.toast.unmarked'), 'data' => new SavingsCircleResource($model->refresh())]);
    }

    /** Günü geçmiş bütün dönemleri işaretler; hesaba ve portföye yazmaz. */
    public function markMissed(int $circle): JsonResponse
    {
        $model = $this->find($circle);
        if (! $model) {
            return $this->notFound('Gün bulunamadı.');
        }
        Gate::authorize('update', $model);
        $this->circles->markMissed($model, BusinessDate::today()->startOfDay());

        return response()->json(['message' => __('circle.toast.marked'), 'data' => new SavingsCircleResource($model->refresh())]);
    }

    /** Dönemlerin hesaba ve portföye yazdığı kayıtlar da silinir. */
    public function destroy(int $circle): JsonResponse
    {
        $model = $this->find($circle);
        if (! $model) {
            return $this->notFound('Gün bulunamadı.');
        }
        Gate::authorize('delete', $model);
        $this->circles->delete($model);

        return response()->json(['message' => __('circle.toast.deleted')]);
    }

    /** Başkasına ait kayıt da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?SavingsCircle
    {
        return SavingsCircle::with('rounds')->whereKey($id)->where('user_id', auth()->id())->first();
    }
}
