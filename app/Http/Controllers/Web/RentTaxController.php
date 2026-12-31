<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveRentalHomeForm;
use App\Http\Requests\Web\SaveRentTaxAnswersForm;
use App\Http\Requests\Web\SaveRentTotalForm;
use App\Models\RentalHome;
use App\Models\RentTaxAnswer;
use App\Services\Rents\RentTaxReport;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Kira beyanı hazırlığı (ADR 0091): yıllık konut kirası ve götürü giderle vergi tahmini. */
class RentTaxController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today();
        $years = RentTaxReport::years($today);
        $year = $request->integer('yil');
        $report = RentTaxReport::of($userId, in_array($year, $years, true) ? $year : RentTaxReport::defaultYear($today), $today);

        return view('rent-tax.index', [
            'report' => $report,
            'years' => $years,
            'today' => $today,
            'sources' => RentTaxReport::sources($userId),
            'editing' => $request->filled('duzenle') ? RentalHome::where('user_id', $userId)->find($request->integer('duzenle')) : null,
        ]);
    }

    public function store(SaveRentalHomeForm $request): RedirectResponse
    {
        RentalHome::create(['user_id' => $request->user()->id, ...$request->home()]);

        return $this->back($request, 'added');
    }

    public function update(SaveRentalHomeForm $request, int $home): RedirectResponse
    {
        $model = $this->find($home);
        Gate::authorize('update', $model);
        $model->update($request->home());

        return $this->back($request, 'updated');
    }

    /** Yılın toplamını elle yazar; boşsa kayıtlara döner. */
    public function total(SaveRentTotalForm $request, int $home): RedirectResponse
    {
        $model = $this->find($home);
        Gate::authorize('update', $model);
        $year = ['year' => (int) $request->validated('year')];
        $minor = $request->minor();
        $minor === null ? $model->totals()->where($year)->delete() : $model->totals()->updateOrCreate($year, ['amount_minor' => $minor]);

        return $this->back($request, $minor === null ? 'totalCleared' : 'totalSaved');
    }

    public function answers(SaveRentTaxAnswersForm $request): RedirectResponse
    {
        $data = $request->validated();
        RentTaxAnswer::updateOrCreate(['user_id' => $request->user()->id, 'year' => (int) $data['year']], $data);

        return $this->back($request, 'answered');
    }

    public function destroy(Request $request, int $home): RedirectResponse
    {
        $model = $this->find($home);
        Gate::authorize('delete', $model);
        $model->delete();

        return $this->back($request, 'deleted');
    }

    /** Kullanıcının baktığı yıla döner. */
    private function back(Request $request, string $toast): RedirectResponse
    {
        $year = $request->integer('year');

        return redirect()->route('rent-tax.index', $year > 0 ? ['yil' => $year] : [])->with('status', __('rentTax.toast.'.$toast));
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): RentalHome
    {
        return RentalHome::whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}
