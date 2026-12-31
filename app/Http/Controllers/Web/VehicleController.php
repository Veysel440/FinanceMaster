<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveVehicleForm;
use App\Models\Project;
use App\Models\Vehicle;
use App\Services\Projects\ProjectReport;
use App\Services\Vehicles\FuelReport;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Araç takibi: son günler ve aylık maliyet (ADR 0089). */
class VehicleController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today()->startOfDay();
        ['open' => $open, 'closed' => $closed] = Vehicle::listOf($userId, $today);

        return view('vehicles.index', [
            'open' => $open,
            'closed' => $closed,
            'costs' => $open->pluck('project')->filter()->unique('id')->mapWithKeys(fn (Project $p) => [$p->id => ProjectReport::of($p)]),
            'fuel' => $open->mapWithKeys(fn (Vehicle $v) => [$v->id => FuelReport::of($v)]),
            'projects' => Project::listOf($userId)->filter(fn (Project $p) => $p->isOngoing())->values(),
            'editing' => $request->filled('duzenle') ? $open->firstWhere('id', $request->integer('duzenle')) : null,
            'today' => $today,
        ]);
    }

    public function store(SaveVehicleForm $request): RedirectResponse
    {
        Vehicle::create(['user_id' => $request->user()->id, ...$request->vehicle()]);

        return redirect()->route('vehicles.index')->with('status', __('vehicle.toast.added'));
    }

    public function update(SaveVehicleForm $request, int $vehicle): RedirectResponse
    {
        $model = $this->find($vehicle);
        Gate::authorize('update', $model);
        $model->update($request->vehicle());

        return redirect()->route('vehicles.index')->with('status', __('vehicle.toast.updated'));
    }

    /** Günü gelen MTV taksitini ödendi işaretler ya da işareti kaldırır; ödeme yapmaz, gider yazmaz. */
    public function mtv(Request $request, int $vehicle): RedirectResponse
    {
        $model = $this->find($vehicle);
        Gate::authorize('update', $model);
        $due = Vehicle::currentMtv(BusinessDate::today()->startOfDay())->toDateString();
        // Eski açık kalmış sayfa bir sonraki taksiti işaretlemesin.
        if (! $model->mtv || $request->input('due') !== $due) {
            return redirect()->route('vehicles.index')->withErrors(['form' => __('vehicle.mtv.stale')]);
        }
        $paid = $request->boolean('paid');
        $model->update(['mtv_paid_due' => $paid ? $due : null]);

        return redirect()->route('vehicles.index')->with('status', __($paid ? 'vehicle.toast.mtvPaid' : 'vehicle.toast.mtvUnpaid'));
    }

    /** İzlemeyi bırakır ya da yeniden başlatır. */
    public function close(Request $request, int $vehicle): RedirectResponse
    {
        $model = $this->find($vehicle);
        Gate::authorize('update', $model);
        $closed = $request->boolean('closed');
        $model->update(['closed_on' => $closed ? BusinessDate::todayString() : null]);

        return redirect()->route('vehicles.index')->with('status', __($closed ? 'vehicle.toast.closed' : 'vehicle.toast.reopened'));
    }

    public function destroy(int $vehicle): RedirectResponse
    {
        $model = $this->find($vehicle);
        Gate::authorize('delete', $model);
        $model->delete();

        return redirect()->route('vehicles.index')->with('status', __('vehicle.toast.deleted'));
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): Vehicle
    {
        return Vehicle::whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}
