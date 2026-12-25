<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveStockTradeForm;
use App\Models\Stock;
use App\Models\StockTrade;
use App\Services\Portfolio\TradeTransfers;
use App\Services\Stocks\StockPortfolio;
use App\Services\Stocks\StockTrades;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Hisse açılışı, alışı ve satışı (ADR 0078). */
class StockTradeController extends Controller
{
    public function __construct(private StockTrades $trades) {}

    public function store(SaveStockTradeForm $request, int $stock): RedirectResponse
    {
        $trade = $this->trades->create((int) $request->user()->id, Stock::findOrFail($stock), $request->trade(), $request->accountId());

        return redirect()->route('stocks.show', $stock)->with('status', __('stocks.toast.'.$trade->side));
    }

    public function edit(StockPortfolio $portfolio, int $stockTrade): View
    {
        $model = $this->find($stockTrade);
        Gate::authorize('update', $model);

        return view('stocks.trade', [
            'trade' => $model,
            'stock' => $model->stock,
            'unitPrice' => $portfolio->priceOf($model),
            'accounts' => TradeTransfers::choices((int) $model->user_id, $model->accountId()),
            'today' => BusinessDate::today(),
        ]);
    }

    public function update(SaveStockTradeForm $request, int $stockTrade): RedirectResponse
    {
        $model = $this->find($stockTrade);
        Gate::authorize('update', $model);
        $this->trades->update($model, $request->trade(), $request->accountId());

        return redirect()->route('stocks.show', $model->stock_id)->with('status', __('portfolio.toast.updated'));
    }

    public function destroy(int $stockTrade): RedirectResponse
    {
        $model = $this->find($stockTrade);
        Gate::authorize('delete', $model);
        $this->trades->delete($model);

        return redirect()->route('stocks.show', $model->stock_id)->with('status', __('portfolio.toast.deleted'));
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): StockTrade
    {
        abort_unless(config('stocks.enabled'), 404);

        return StockTrade::with('transfer', 'stock')->whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}
