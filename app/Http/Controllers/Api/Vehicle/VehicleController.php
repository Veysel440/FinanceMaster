<?php

namespace App\Http\Controllers\Api\Vehicle;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicle\SaveVehicleRequest;
use App\Http\Resources\Vehicle\VehicleResource;
use App\Models\Vehicle;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Araç takibi: son günler, maliyet ve yakıt (ADR 0089, 0090). */
class VehicleController extends Controller
{
    /** Son günü en yakın (ya da geçmiş) olan önce; izlenmeyenler (`closed_on` dolu) sonda. */
    public function index(Request $request): JsonResponse
    {
        ['open' => $open, 'closed' => $closed] = Vehicle::listOf((int) $request->user()->id, BusinessDate::today()->startOfDay());

        return response()->json(['data' => VehicleResource::collection($open->concat($closed))]);
    }

    /** `Idempotency-Key` desteklenir. */
    public function store(SaveVehicleRequest $request): JsonResponse
    {
        $vehicle = Vehicle::create(['user_id' => $request->user()->id, ...$request->vehicle()]);

        return response()->json(['message' => __('vehicle.toast.added'), 'data' => new VehicleResource($vehicle)], 201);
    }

    /** Gönderilmeyen tarih ve proje korunur, null siler. `mtv_amount` gönderilmezse silinir. */
    public function update(SaveVehicleRequest $request, int $vehicle): JsonResponse
    {
        $model = $this->find($vehicle);
        if (! $model) {
            return $this->notFound('Araç bulunamadı.');
        }
        Gate::authorize('update', $model);
        $model->update($request->vehicle());

        return response()->json(['message' => __('vehicle.toast.updated'), 'data' => new VehicleResource($model)]);
    }

    /** Günü gelen MTV taksitini (`mtv_current.due`) ödendi işaretler ya da işareti kaldırır; ödeme yapmaz, gider yazmaz. */
    public function mtv(Request $request, int $vehicle): JsonResponse
    {
        $request->validate(['due' => ['required', 'date_format:Y-m-d'], 'paid' => ['required', 'boolean']]);
        $model = $this->find($vehicle);
        if (! $model) {
            return $this->notFound('Araç bulunamadı.');
        }
        Gate::authorize('update', $model);
        // Eski açık kalmış ekran bir sonraki taksiti işaretlemesin.
        if (! $model->mtv || $request->input('due') !== Vehicle::currentMtv(BusinessDate::today()->startOfDay())->toDateString()) {
            throw ValidationException::withMessages(['due' => __('vehicle.mtv.stale')]);
        }
        $paid = $request->boolean('paid');
        $model->update(['mtv_paid_due' => $paid ? $request->input('due') : null]);

        return response()->json(['message' => __($paid ? 'vehicle.toast.mtvPaid' : 'vehicle.toast.mtvUnpaid'), 'data' => new VehicleResource($model)]);
    }

    /** İzlemeyi bırakır ya da yeniden başlatır. */
    public function close(Request $request, int $vehicle): JsonResponse
    {
        $request->validate(['closed' => ['required', 'boolean']]);
        $model = $this->find($vehicle);
        if (! $model) {
            return $this->notFound('Araç bulunamadı.');
        }
        Gate::authorize('update', $model);
        $closed = $request->boolean('closed');
        $model->update(['closed_on' => $closed ? BusinessDate::todayString() : null]);

        return response()->json(['message' => __($closed ? 'vehicle.toast.closed' : 'vehicle.toast.reopened'), 'data' => new VehicleResource($model)]);
    }

    /** Proje ve giderler durur; yakıt giderlerinin litre ve kilometre bilgisi silinir. */
    public function destroy(int $vehicle): JsonResponse
    {
        $model = $this->find($vehicle);
        if (! $model) {
            return $this->notFound('Araç bulunamadı.');
        }
        Gate::authorize('delete', $model);
        $model->delete();

        return response()->json(['message' => __('vehicle.toast.deleted')]);
    }

    /** Başkasına ait kayıt da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?Vehicle
    {
        return Vehicle::whereKey($id)->where('user_id', auth()->id())->first();
    }
}
