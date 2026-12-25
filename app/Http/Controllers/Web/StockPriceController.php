<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveStockPricesForm;
use App\Models\Stock;
use App\Services\Portfolio\Asset;
use App\Services\Stocks\StockPortfolio;
use App\Services\Stocks\StockTrades;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Eldeki bütün hisselerin fiyatı tek formda (ADR 0078). Hisse sayfasındaki tek fiyat da buraya yazılır. */
class StockPriceController extends Controller
{
    public function edit(Request $request, StockPortfolio $portfolio): View
    {
        abort_unless(config('stocks.enabled'), 404);
        $today = BusinessDate::today();
        $held = array_values(array_filter($portfolio->for((int) $request->user()->id, [$today])['assets'], fn (Asset $a) => $a->quantity() > 0));

        return view('stocks.prices', [
            'held' => $held,
            'stocks' => Stock::whereIn('id', array_column($held, 'stockId'))->get()->keyBy('id'),
            'today' => $today,
        ]);
    }

    public function update(SaveStockPricesForm $request, StockTrades $trades): RedirectResponse
    {
        $prices = $request->prices();
        if ($prices !== []) {
            $trades->savePrices((int) $request->user()->id, (string) $request->validated('day'), $prices);
        }
        // Tek hissenin sayfasından geldiyse oraya döner.
        $stockId = $request->boolean('single') ? array_key_first($prices) : null;

        return redirect()->to($stockId === null ? route('portfolio.index').'#hisseler' : route('stocks.show', $stockId))
            ->with('status', trans_choice('stocks.toast.prices', count($prices), ['count' => count($prices)]));
    }
}
