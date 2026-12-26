<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreStockForm;
use App\Models\Stock;
use App\Services\Stocks\StockList;
use App\Services\Stocks\StockSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/** BIST hisselerinde arama ve borsa kavramları (ADR 0077, 0081). Yalnızca izleme: fiyat göstermez (dağıtma izni yok), alım satım tutmaz. */
class StockController extends Controller
{
    private const PER_PAGE = 50;

    /** Liste herkese ortaktır: kullanıcı başına günde bu kadar kod eklenir. */
    private const DAILY_ADDS = 10;

    public function index(Request $request, StockSearch $search, StockList $list): View
    {
        abort_unless(config('stocks.enabled'), 404);

        $query = $request->query('q');
        $query = is_string($query) ? mb_substr(trim($query), 0, 60) : '';
        $found = $search->find($query);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $code = StockSearch::fold($query);

        return view('stocks.index', [
            'query' => $query,
            'stocks' => new LengthAwarePaginator($found->forPage($page, self::PER_PAGE), $found->count(), self::PER_PAGE, $page, [
                'path' => route('stocks.index'), 'query' => $query === '' ? [] : ['q' => $query],
            ]),
            'syncedAt' => $list->syncedAt(),
            // Aranan şey bir hisse koduna benziyor ve listede yoksa eklenebilir.
            'addable' => preg_match(Stock::CODE, $code) === 1 && $found->first()?->live_code !== $code ? $code : null,
        ]);
    }

    /** Kavramlar sabit metindir; tavsiye içermez. */
    public function terms(): View
    {
        abort_unless(config('stocks.enabled'), 404);

        return view('stocks.terms');
    }

    public function store(StoreStockForm $request): RedirectResponse
    {
        $code = (string) $request->validated('code');
        $back = redirect()->route('stocks.index', ['q' => $code]);
        if (Stock::where('live_code', $code)->exists()) {
            return $back->with('status', __('stocks.add.exists', ['code' => $code]));
        }
        if (! RateLimiter::attempt('stock-add:'.$request->user()->id, self::DAILY_ADDS, fn () => true, 86_400)) {
            return $back->withErrors(['code' => __('stocks.add.limit')]);
        }
        Stock::createOrFirst(['live_code' => $code], ['code' => $code]);

        return $back->with('status', __('stocks.add.done', ['code' => $code]));
    }
}
