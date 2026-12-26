<?php

namespace App\Http\Controllers\Web;

use App\Domain\Market\MarketSymbol;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SavePortfolioTradeForm;
use App\Models\Account;
use App\Models\PortfolioTrade;
use App\Services\Market\MarketRates;
use App\Services\Market\StoredRate;
use App\Services\Portfolio\Asset;
use App\Services\Portfolio\Portfolio;
use App\Services\Portfolio\PortfolioTrades;
use App\Services\Portfolio\TradeTransfers;
use App\Services\Stocks\StockDividends;
use App\Services\Stocks\StockLevels;
use App\Services\Stocks\StockPortfolio;
use App\Support\BusinessDate;
use App\View\PortfolioView;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Portföy: altın ve döviz kayıtları (ADR 0040), toplamda hisseler de (ADR 0078). */
class PortfolioController extends Controller
{
    private const PER_PAGE = 25;

    /** Grafikteki ay sonu sayısı. */
    private const MONTHS = 12;

    public function __construct(private PortfolioTrades $trades, private MarketRates $rates) {}

    public function index(Request $request, Portfolio $portfolio, StockPortfolio $stockPortfolio, StockLevels $levels, StockDividends $dividends): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today();
        $dates = [];
        for ($i = self::MONTHS - 1; $i >= 0; $i--) {
            $dates[] = $today->startOfMonth()->subMonthsNoOverflow($i)->subDay();
        }
        $dates[] = $today;

        $asked = $request->query('varlik');
        $filter = is_string($asked) ? MarketSymbol::tryFrom($asked) : null;
        $result = $portfolio->for($userId, $dates);
        $held = array_column(array_filter($result['assets'], fn (Asset $a) => $a->quantity() > 0), 'symbol');
        $stocks = $stockPortfolio->for($userId, $dates)['assets'];
        $form = $this->form($userId);

        return view('portfolio.index', [
            'stocks' => $stocks,
            // Kaydı kalmamış hissenin temettüsü toplama girmez: karşısında maliyet ve satış kârı yoktur.
            'dividends' => $dividends->total($userId, array_map(fn (Asset $a) => (int) $a->stockId, $stocks)),
            'levels' => $stocks === [] ? [] : $levels->for($userId),
            'p' => PortfolioView::build([...$result['assets'], ...$stocks], array_map(fn (CarbonImmutable $d) => $d->toDateString(), $dates)),
            'gains' => $result['gains'],
            // Fiyatı şu an yenilenemeyen varlıklar: değer yaklaşıktır.
            'stale' => array_values(array_filter($held, fn (string $s) => ! isset($form['rates'][$s]) || $form['rates'][$s]->isStale())),
            'filter' => $filter,
            'symbols' => array_values(array_filter(MarketSymbol::cases(), fn (MarketSymbol $s) => in_array($s->value, array_column($result['assets'], 'symbol'), true))),
            'records' => PortfolioTrade::where('user_id', $userId)
                ->when($filter !== null, fn ($q) => $q->where('symbol', $filter->value))
                ->orderByDesc('traded_on')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString(),
            ...$form,
        ]);
    }

    public function store(SavePortfolioTradeForm $request): RedirectResponse
    {
        $trade = $this->trades->create((int) $request->user()->id, $request->trade(), $request->accountId());

        return redirect()->route('portfolio.index')->with('status', __('portfolio.toast.'.$trade->side).$request->priceNote());
    }

    public function edit(int $trade): View
    {
        $model = $this->find($trade);
        Gate::authorize('update', $model);

        return view('portfolio.edit', ['trade' => $model, ...$this->form((int) $model->user_id, $model->accountId())]);
    }

    public function update(SavePortfolioTradeForm $request, int $trade): RedirectResponse
    {
        $model = $this->find($trade);
        Gate::authorize('update', $model);
        $this->trades->update($model, $request->trade(), $request->accountId());

        return redirect()->route('portfolio.index')->with('status', __('portfolio.toast.updated').$request->priceNote());
    }

    public function destroy(int $trade): RedirectResponse
    {
        $model = $this->find($trade);
        Gate::authorize('delete', $model);
        $this->trades->delete($model);

        return redirect()->route('portfolio.index')->with('status', __('portfolio.toast.deleted'));
    }

    /** @return array{accounts: Collection<int, Account>, foreign: list<string>, rates: array<string, StoredRate>, today: CarbonImmutable} */
    private function form(int $userId, ?int $linked = null): array
    {
        return [
            'accounts' => TradeTransfers::choices($userId, $linked),
            'foreign' => array_values(Account::where('user_id', $userId)->whereNull('archived_at')->where('currency', '<>', 'TRY')->orderBy('id')->pluck('currency')->unique()->all()),
            'rates' => array_column($this->rates->latest(), null, 'symbol'),
            'today' => BusinessDate::today(),
        ];
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): PortfolioTrade
    {
        return PortfolioTrade::with('transfer')->whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}
