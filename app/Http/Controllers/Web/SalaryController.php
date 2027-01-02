<?php

namespace App\Http\Controllers\Web;

use App\Domain\Salary\Payroll;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveSalaryEntryForm;
use App\Models\SalaryEntry;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Maaş ve vergi dilimi (ADR 0100): brüt maaştan yılın aylık neti. Yalnızca hesaptır; gelir kaydı açmaz. */
class SalaryController extends Controller
{
    public function index(Request $request): View
    {
        $today = BusinessDate::today();
        $userId = (int) $request->user()->id;
        $rules = Payroll::rules($today->year);
        $rows = $rules === null ? [] : Payroll::year($rules, SalaryEntry::monthsOf($userId, $today->year));

        return view('salary.index', [
            'year' => $today->year,
            'month' => $today->month,
            'known' => $rules !== null,
            'rows' => $rows,
            'return' => $rules === null ? null : Payroll::annualReturn($rules, $rows),
            'entries' => SalaryEntry::where('user_id', $userId)->orderByDesc('month')->orderBy('kind')->get(),
        ]);
    }

    /** Aynı ayın aynı türdeki kaydı varsa değişir. */
    public function store(SaveSalaryEntryForm $request): RedirectResponse
    {
        $entry = $request->entry();
        SalaryEntry::updateOrCreate(['user_id' => (int) $request->user()->id, 'month' => $entry['month'], 'kind' => $entry['kind']], $entry);

        return redirect()->route('salary.index')->with('status', __('salary.saved'));
    }

    public function destroy(int $entry): RedirectResponse
    {
        $model = SalaryEntry::whereKey($entry)->where('user_id', auth()->id())->first() ?? abort(404);
        Gate::authorize('delete', $model);
        $model->delete();

        return redirect()->route('salary.index')->with('status', __('salary.deleted'));
    }
}
