<?php

namespace App\Http\Controllers\Api\Warranty;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveWarrantyForm;
use App\Http\Resources\Warranty\WarrantyResource;
use App\Models\Warranty;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Garanti ve iade takibi (ADR 0086). */
class WarrantyController extends Controller
{
    /** Son günü en yakın olan önce; izlenmeyenler (`closed_on` dolu) sonda. */
    public function index(Request $request): JsonResponse
    {
        ['open' => $open, 'closed' => $closed] = Warranty::listOf((int) $request->user()->id, BusinessDate::today());

        return response()->json(['data' => WarrantyResource::collection($open->concat($closed))]);
    }

    /** `Idempotency-Key` desteklenir. */
    public function store(SaveWarrantyForm $request): JsonResponse
    {
        $warranty = Warranty::create(['user_id' => $request->user()->id, ...$request->validated()]);

        return response()->json(['message' => __('warranty.toast.added'), 'data' => new WarrantyResource($warranty)], 201);
    }

    /** Bağlı harcama değişmez. */
    public function update(SaveWarrantyForm $request, int $warranty): JsonResponse
    {
        $model = $this->find($warranty);
        if (! $model) {
            return $this->notFound('Ürün bulunamadı.');
        }
        Gate::authorize('update', $model);
        $model->update($request->validated());

        return response()->json(['message' => __('warranty.toast.updated'), 'data' => new WarrantyResource($model)]);
    }

    /** İzlemeyi bırakır ya da yeniden başlatır. */
    public function close(Request $request, int $warranty): JsonResponse
    {
        $request->validate(['closed' => ['required', 'boolean']]);
        $model = $this->find($warranty);
        if (! $model) {
            return $this->notFound('Ürün bulunamadı.');
        }
        Gate::authorize('update', $model);
        $closed = $request->boolean('closed');
        $model->update(['closed_on' => $closed ? BusinessDate::todayString() : null]);

        return response()->json(['message' => __($closed ? 'warranty.toast.closed' : 'warranty.toast.reopened'), 'data' => new WarrantyResource($model)]);
    }

    /** Harcama kaydı durur. */
    public function destroy(int $warranty): JsonResponse
    {
        $model = $this->find($warranty);
        if (! $model) {
            return $this->notFound('Ürün bulunamadı.');
        }
        Gate::authorize('delete', $model);
        $model->delete();

        return response()->json(['message' => __('warranty.toast.deleted')]);
    }

    /** Başkasına ait kayıt da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?Warranty
    {
        return Warranty::whereKey($id)->where('user_id', auth()->id())->first();
    }
}
