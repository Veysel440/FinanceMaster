<?php

namespace App\Http\Controllers\Web;

use App\Actions\Salary\ApplySalary;
use App\Domain\Salary\Payroll;
use App\Exceptions\DomainConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\ApplySalaryForm;
use App\Http\Requests\Web\LinkSalaryForm;
use App\Http\Requests\Web\SaveSalaryEntryForm;
use App\Models\SalaryEntry;
use App\Models\SalaryLink;
use App\Services\Rents\Rents;
use App\Services\Salary\SalaryNets;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Maaş ve vergi dilimi (ADR 0100): brüt maaştan yılın aylık neti. Düzenli gelir yalnızca onayla değişir (ADR 0101). */
class SalaryController extends Controller
{
    public function index(Request $request): View
    {
        $today = BusinessDate::today();
        $userId = (int) $request->user()->id;
        $rules = Payroll::rules($today->year);
        $entries = SalaryEntry::of($userId);
        $rows = $rules === null ? [] : Payroll::year($rules, SalaryEntry::monthsOf($entries, $today->year));

        $link = SalaryLink::with('rule.category:id,name')->where('user_id', $userId)->first();
        $next = $link?->rule->isPaused() ? null : $link?->rule->next_run_on;
        $nets = $next === null ? null : SalaryNets::of($userId);

        return view('salary.index', [
            'link' => $link,
            'next' => $next,
            'nextNet' => $nets?->on($next),
            'newNet' => $nets?->changed($link->rule, $next),
            'candidates' => $link !== null || $rows === [] ? collect() : Rents::eligible($userId)->where('type', 'income')->with('category:id,name')->orderByDesc('amount_minor')->orderBy('id')->get(),
            'year' => $today->year,
            'month' => $today->month,
            'known' => $rules !== null,
            'rows' => $rows,
            'return' => $rules === null ? null : Payroll::annualReturn($rules, $rows),
            'entries' => $entries->reverse(),
        ]);
    }

    /** Aynı ayın aynı türdeki kaydı varsa değişir. */
    public function store(SaveSalaryEntryForm $request): RedirectResponse
    {
        $entry = $request->entry();
        SalaryEntry::updateOrCreate(['user_id' => (int) $request->user()->id, 'month' => $entry['month'], 'kind' => $entry['kind']], $entry);

        return redirect()->route('salary.index')->with('status', __('salary.saved'));
    }

    public function link(LinkSalaryForm $request): RedirectResponse
    {
        $request->save();

        return $this->toLink()->with('status', __('salary.link.linked'));
    }

    public function unlink(Request $request): RedirectResponse
    {
        SalaryLink::where('user_id', $request->user()->id)->delete();

        return $this->toLink()->with('status', __('salary.link.unlinked'));
    }

    /** Ekranda görülen neti düzenli gelire yazar. */
    public function apply(ApplySalaryForm $request, ApplySalary $apply): RedirectResponse
    {
        $link = SalaryLink::where('user_id', $request->user()->id)->first() ?? abort(404);
        try {
            $apply->handle($link, (string) $request->validated('on'), (string) $request->validated('amount'));
        } catch (DomainConflict $e) {
            return $this->toLink()->withErrors(['amount' => $e->getMessage()], 'link');
        }

        return $this->toLink()->with('status', __('salary.link.applied'));
    }

    private function toLink(): RedirectResponse
    {
        return redirect()->to(route('salary.index').'#duzenli-gelir');
    }

    public function destroy(int $entry): RedirectResponse
    {
        $model = SalaryEntry::whereKey($entry)->where('user_id', auth()->id())->first() ?? abort(404);
        Gate::authorize('delete', $model);
        $model->delete();

        return redirect()->route('salary.index')->with('status', __('salary.deleted'));
    }
}
