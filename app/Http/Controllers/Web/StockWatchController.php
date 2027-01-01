<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveStockWatchForm;
use App\Models\Stock;
use App\Models\StockWatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** Hisse takip listesi (ADR 0097). */
class StockWatchController extends Controller
{
    /** Hisse yoksa ekler, varsa notunu değiştirir; not gönderilmezse eldeki kalır. */
    public function store(SaveStockWatchForm $request): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $code = (string) $request->validated('code');
        $stock = Stock::where('live_code', $code)->first() ?? abort(404);
        $watch = StockWatch::where('user_id', $userId)->where('stock_id', $stock->id)->first();
        $back = redirect()->to(route('stocks.index').'#takip');

        if ($watch === null) {
            if (StockWatch::where('user_id', $userId)->count() >= StockWatch::MAX_PER_USER) {
                return $back->withErrors(['code' => __('stocks.watch.limit', ['max' => StockWatch::MAX_PER_USER])]);
            }
            $watch = StockWatch::createOrFirst(['user_id' => $userId, 'stock_id' => $stock->id]);
        }
        if ($request->has('note')) {
            Gate::authorize('update', $watch);
            $watch->update(['note' => $request->validated('note')]);

            return $back->with('status', __('stocks.watch.noteSaved', ['code' => $code]));
        }

        return $back->with('status', __('stocks.watch.added', ['code' => $code]));
    }

    public function destroy(int $watch): RedirectResponse
    {
        abort_unless(config('stocks.enabled'), 404);
        $model = StockWatch::whereKey($watch)->where('user_id', auth()->id())->first() ?? abort(404);
        Gate::authorize('delete', $model);
        $model->delete();

        return redirect()->route('stocks.index')->with('status', __('stocks.watch.removed', ['code' => $model->stock->code]));
    }
}
