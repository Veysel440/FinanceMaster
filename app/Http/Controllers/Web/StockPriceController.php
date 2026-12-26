<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveStockPricesForm;
use App\Models\Stock;
use App\Services\Portfolio\Asset;
use App\Services\Stocks\StockLevels;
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
        $held = array_values(array_filter($portfolio->for((int) $request->user()->id, [$today])['assets'], fn (Asset $a) => $a->isHeld()));

        return view('stocks.prices', [
            'held' => $held,
            'stocks' => Stock::whereIn('id', array_column($held, 'stockId'))->get()->keyBy('id'),
            'today' => $today,
        ]);
    }

    public function update(SaveStockPricesForm $request, StockTrades $trades, StockPortfolio $portfolio, StockLevels $levels): RedirectResponse
    {
        $prices = $request->prices();
        if ($prices !== []) {
            $trades->savePrices((int) $request->user()->id, (string) $request->validated('day'), $prices);
        }
        // Tek hissenin sayfasından geldiyse oraya döner.
        $stockId = $request->boolean('single') ? array_key_first($prices) : null;

        return redirect()->to($stockId === null ? route('portfolio.index').'#hisseler' : route('stocks.show', $stockId))
            ->with('status', implode(' ', [trans_choice('stocks.toast.prices', count($prices), ['count' => count($prices)]), ...$this->alerts((int) $request->user()->id, $prices, $portfolio, $levels)]));
    }

    /**
     * Fiyatı yazılan hisselerde geçilmiş seviyeler (ADR 0080).
     *
     * @param  array<int, int>  $prices
     * @return list<string>
     */
    private function alerts(int $userId, array $prices, StockPortfolio $portfolio, StockLevels $levels): array
    {
        $set = array_intersect_key($levels->for($userId), $prices);
        if ($set === []) {
            return [];
        }
        $lines = [];
        foreach ($portfolio->for($userId, [BusinessDate::today()])['assets'] as $asset) {
            // Yazılan gün geçmişse son fiyat başkadır: uyarı hep son fiyata göredir.
            foreach (($set[$asset->stockId] ?? null)?->alerts($asset->price['price']) ?? [] as $name) {
                $lines[] = __('stocks.levels.passed.'.$name, ['code' => $asset->code]);
            }
        }

        return $lines;
    }
}
