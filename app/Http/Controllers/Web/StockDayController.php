<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveStockDayForm;
use App\Models\StockDay;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Borsa günleri (ADR 0098): talep toplama, temettü ve bilanço günü. Günleri kullanıcı yazar. */
class StockDayController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(config('stocks.enabled'), 404);

        $today = BusinessDate::today()->toDateString();
        [$next, $past] = StockDay::where('user_id', $request->user()->id)->orderBy('on_date')->orderBy('id')->get()
            ->partition(fn (StockDay $d) => $d->on_date->toDateString() >= $today);

        return view('stocks.days', ['next' => $next, 'past' => $past->reverse(), 'today' => $today]);
    }

    public function store(SaveStockDayForm $request): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $back = redirect()->route('stocks.days');
        if (StockDay::where('user_id', $userId)->count() >= StockDay::MAX_PER_USER) {
            return $back->withInput()->withErrors(['name' => __('stocks.days.limit', ['max' => StockDay::MAX_PER_USER])]);
        }
        StockDay::create([...$request->validated(), 'user_id' => $userId]);

        return $back->with('status', __('stocks.days.added'));
    }

    public function destroy(int $day): RedirectResponse
    {
        abort_unless(config('stocks.enabled'), 404);
        $model = StockDay::whereKey($day)->where('user_id', auth()->id())->first() ?? abort(404);
        Gate::authorize('delete', $model);
        $model->delete();

        return redirect()->route('stocks.days')->with('status', __('stocks.days.removed'));
    }
}
