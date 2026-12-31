<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveWarrantyForm;
use App\Models\Warranty;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Garanti ve iade takibi (ADR 0086). */
class WarrantyController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today()->startOfDay();
        [$open, $closed] = Warranty::with('transaction')->where('user_id', $userId)->orderByDesc('delivered_on')->orderByDesc('id')->get()
            ->partition(fn (Warranty $w) => $w->closed_on === null);

        return view('warranties.index', [
            // Son günü en yakın olan üstte, süresi dolanlar altta.
            'open' => $open->sortBy(fn (Warranty $w) => $w->nextDeadline($today)?->toDateString() ?? '9999')->values(),
            'closed' => $closed->sortByDesc('closed_on')->values(),
            'editing' => $request->filled('duzenle') ? $open->firstWhere('id', $request->integer('duzenle')) : null,
            'purchase' => $request->filled('islem') ? SaveWarrantyForm::purchases($userId)->find($request->integer('islem')) : null,
            'today' => $today,
        ]);
    }

    public function store(SaveWarrantyForm $request): RedirectResponse
    {
        Warranty::create(['user_id' => $request->user()->id, ...$request->validated()]);

        return redirect()->route('warranties.index')->with('status', __('warranty.toast.added'));
    }

    public function update(SaveWarrantyForm $request, int $warranty): RedirectResponse
    {
        $model = $this->find($warranty);
        Gate::authorize('update', $model);
        $model->update($request->validated());

        return redirect()->route('warranties.index')->with('status', __('warranty.toast.updated'));
    }

    /** İzlemeyi bırakır ya da yeniden başlatır. */
    public function close(Request $request, int $warranty): RedirectResponse
    {
        $model = $this->find($warranty);
        Gate::authorize('update', $model);
        $closed = $request->boolean('closed');
        $model->update(['closed_on' => $closed ? BusinessDate::todayString() : null]);

        return redirect()->route('warranties.index')->with('status', __($closed ? 'warranty.toast.closed' : 'warranty.toast.reopened'));
    }

    public function destroy(int $warranty): RedirectResponse
    {
        $model = $this->find($warranty);
        Gate::authorize('delete', $model);
        $model->delete();

        return redirect()->route('warranties.index')->with('status', __('warranty.toast.deleted'));
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): Warranty
    {
        return Warranty::whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}
