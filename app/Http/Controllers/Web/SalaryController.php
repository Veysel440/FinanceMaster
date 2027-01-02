<?php

namespace App\Http\Controllers\Web;

use App\Actions\Salary\ApplySalary;
use App\Exceptions\DomainConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\ApplySalaryForm;
use App\Http\Requests\Web\LinkSalaryForm;
use App\Http\Requests\Web\SaveSalaryEntryForm;
use App\Models\SalaryEntry;
use App\Models\SalaryLink;
use App\Services\Salary\SalaryReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Maaş ve vergi dilimi (ADR 0100): brüt maaştan yılın aylık neti. Düzenli gelir yalnızca onayla değişir (ADR 0101). */
class SalaryController extends Controller
{
    public function index(Request $request): View
    {
        return view('salary.index', SalaryReport::for((int) $request->user()->id));
    }

    /** Aynı ayın aynı türdeki kaydı varsa değişir. */
    public function store(SaveSalaryEntryForm $request): RedirectResponse
    {
        $request->save();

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
