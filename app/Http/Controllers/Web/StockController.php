<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreStockForm;
use App\Http\Requests\Web\TryStockMathForm;
use App\Models\StockWatch;
use App\Services\Stocks\StockList;
use App\Services\Stocks\StockSearch;
use App\Services\Stocks\StockStart;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/** BIST hisselerinde arama, borsa kavramları, başlangıç sayfası ve hesaplayıcılar (ADR 0077, 0081, 0097). Yalnızca izleme: fiyat göstermez (dağıtma izni yok), alım satım tutmaz. */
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
        $watches = StockWatch::with('stock')->where('user_id', $request->user()->id)->get()->sortBy('stock.code')->values();

        return view('stocks.index', [
            'query' => $query,
            'watches' => $watches,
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

    /** Halka arz ve vergi rehberi (ADR 0098): sabit metin. */
    public function guide(): View
    {
        abort_unless(config('stocks.enabled'), 404);

        return view('stocks.guide');
    }

    /** "Başlamadan önce": kullanıcının kendi kayıtlarından üç bilgi; tavsiye değildir. */
    public function start(Request $request, StockStart $start): View
    {
        abort_unless(config('stocks.enabled'), 404);

        return view('stocks.start', ['start' => $start->for((int) $request->user()->id, BusinessDate::today()->startOfDay())]);
    }

    public function calc(Request $request): View
    {
        abort_unless(config('stocks.enabled'), 404);

        return view('stocks.calc', ['inputs' => TryStockMathForm::stored($request)]);
    }

    public function runCalc(TryStockMathForm $request): RedirectResponse
    {
        return redirect()->to(route('stocks.calc').'#'.$request->remember());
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
