<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreStockForm;
use App\Services\Stocks\StockList;
use App\Services\Stocks\StockSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/** BIST hisselerinde arama ve borsa kavramları (ADR 0077, 0081). Yalnızca izleme: fiyat göstermez (dağıtma izni yok), alım satım tutmaz. */
class StockController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request, StockSearch $search, StockList $list): View
    {
        abort_unless(config('stocks.enabled'), 404);

        $query = $request->query('q');
        $query = is_string($query) ? mb_substr(trim($query), 0, 60) : '';
        $found = $search->find($query);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('stocks.index', [
            'query' => $query,
            'stocks' => new LengthAwarePaginator($found->forPage($page, self::PER_PAGE), $found->count(), self::PER_PAGE, $page, [
                'path' => route('stocks.index'), 'query' => $query === '' ? [] : ['q' => $query],
            ]),
            'syncedAt' => $list->syncedAt(),
            'addable' => StockSearch::addable($query, $found),
        ]);
    }

    /** Kavramlar sabit metindir; tavsiye içermez. */
    public function terms(): View
    {
        abort_unless(config('stocks.enabled'), 404);

        return view('stocks.terms');
    }

    public function store(StoreStockForm $request, StockList $list): RedirectResponse
    {
        $code = (string) $request->validated('code');
        $back = redirect()->route('stocks.index', ['q' => $code]);
        $result = $list->add((int) $request->user()->id, $code);

        return $result === 'limit'
            ? $back->withErrors(['code' => __('stocks.add.limit')])
            : $back->with('status', __('stocks.add.'.$result, ['code' => $code]));
    }
}
