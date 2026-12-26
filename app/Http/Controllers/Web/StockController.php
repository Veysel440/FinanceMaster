<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreStockForm;
use App\Models\Stock;
use App\Models\StockEvent;
use App\Models\StockTrade;
use App\Services\Portfolio\TradeTransfers;
use App\Services\Stocks\StockDividends;
use App\Services\Stocks\StockLevels;
use App\Services\Stocks\StockList;
use App\Services\Stocks\StockPortfolio;
use App\Services\Stocks\StockSearch;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/** BIST hisselerinde arama (ADR 0077) ve hisse sayfası (ADR 0078). Piyasa fiyatı göstermez: dağıtma izni yok. */
class StockController extends Controller
{
    private const PER_PAGE = 50;

    private const TRADES_PER_PAGE = 25;

    /** Hisse sayfasında gösterilen son yazılmış fiyatlar. */
    private const RECENT_PRICES = 5;

    /** Hisse sayfasındaki formlar, "islem" sorgusuyla seçilir. */
    private const FORMS = ['elimde', 'alis', 'satis', 'bolunme', 'temettu', 'fiyat', 'seviye'];

    /** Yalnızca bedellisi yazılmış hissede. */
    private const RIGHTS_FORMS = ['hak-kullan', 'hak-sat'];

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

    /** Bir hissenin sayfası. Özellik kapalıysa yalnızca kaydı olan görür: yazılmış kayıt kaybolmaz. */
    public function show(Request $request, StockPortfolio $portfolio, StockLevels $levels, StockDividends $dividends, int $stock): View
    {
        $model = Stock::findOrFail($stock);
        $userId = (int) $request->user()->id;
        $own = StockTrade::where('user_id', $userId)->where('stock_id', $model->id);
        abort_unless(config('stocks.enabled') || (clone $own)->exists(), 404);

        $today = BusinessDate::today();
        $result = $portfolio->for($userId, [$today], $model->id);
        $trades = $own->orderByDesc('traded_on')->orderByDesc('id')->paginate(self::TRADES_PER_PAGE)->withQueryString();
        $events = StockEvent::where('user_id', $userId)->where('stock_id', $model->id)->orderByDesc('split_on')->get();
        $form = $request->query('islem');
        $forms = $trades->total() === 0 ? ['elimde', 'alis'] : [...self::FORMS, ...$events->whereNotNull('rights_ratio')->isEmpty() ? [] : self::RIGHTS_FORMS];

        return view('stocks.show', [
            'stock' => $model,
            'asset' => $result['assets'][0] ?? null,
            'gains' => $result['gains'],
            'trades' => $trades,
            'events' => $events,
            'levels' => $levels->for($userId, $model->id)[$model->id] ?? null,
            'dividends' => $dividends->of($userId, $model->id),
            'incomes' => $form === 'temettu' ? StockDividends::incomesFor($userId) : collect(),
            'typed' => array_reverse(array_slice($portfolio->typed($userId, $model->id), -self::RECENT_PRICES)),
            'form' => in_array($form, [...self::FORMS, ...$forms], true) ? $form : ($trades->total() === 0 ? 'elimde' : 'alis'),
            'forms' => $forms,
            'accounts' => TradeTransfers::choices($userId),
            'today' => $today,
        ]);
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
