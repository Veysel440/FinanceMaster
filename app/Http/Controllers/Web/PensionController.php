<?php

namespace App\Http\Controllers\Web;

use App\Domain\Pension\PensionRules;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SavePensionContractForm;
use App\Models\PensionContract;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Bireysel emeklilik sözleşmeleri (ADR 0102). */
class PensionController extends Controller
{
    public function index(Request $request): View
    {
        $today = BusinessDate::today()->startOfDay();
        $contracts = PensionContract::where('user_id', $request->user()->id)->orderBy('started_on')->orderBy('id')->get();

        return view('pension.index', [
            'contracts' => $contracts,
            'editing' => $request->filled('duzenle') ? $contracts->firstWhere('id', $request->integer('duzenle')) : null,
            'yearly' => PensionRules::yearly(12 * (int) $contracts->sum('monthly_minor'), $today->year),
            'today' => $today,
        ]);
    }

    public function store(SavePensionContractForm $request): RedirectResponse
    {
        PensionContract::create(['user_id' => $request->user()->id, ...$request->contract()]);

        return $this->done('added');
    }

    public function update(SavePensionContractForm $request, int $contract): RedirectResponse
    {
        $model = $this->find($contract);
        Gate::authorize('update', $model);
        $model->update($request->contract());

        return $this->done('updated');
    }

    public function destroy(int $contract): RedirectResponse
    {
        $model = $this->find($contract);
        Gate::authorize('delete', $model);
        $model->delete();

        return $this->done('deleted');
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): PensionContract
    {
        return PensionContract::whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }

    private function done(string $toast): RedirectResponse
    {
        return redirect()->route('pension.index')->with('status', __('pension.toast.'.$toast));
    }
}
