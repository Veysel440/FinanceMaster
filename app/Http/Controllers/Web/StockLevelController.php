<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveStockLevelsForm;
use App\Http\Requests\Web\TryStockRiskForm;
use App\Models\Stock;
use App\Services\Stocks\StockLevels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Seviyeler, risk ve kaldıraç hesabı, kavramlar (ADR 0080). Hiçbiri alım satım önermez. */
class StockLevelController extends Controller
{
    public function update(SaveStockLevelsForm $request, StockLevels $levels, int $stock): RedirectResponse
    {
        $model = Stock::findOrFail($stock);
        $prices = $request->prices();
        $levels->save((int) $request->user()->id, $model->id, $prices);

        return redirect()->route('stocks.show', $model->id)->with('status', __('stocks.toast.'.(array_filter($prices) === [] ? 'levelsGone' : 'levels')));
    }

    public function risk(Request $request): View
    {
        abort_unless(config('stocks.enabled'), 404);

        return view('stocks.risk', TryStockRiskForm::stored($request));
    }

    public function tryRisk(TryStockRiskForm $request): RedirectResponse
    {
        $request->remember();

        return redirect()->to(route('stocks.risk').'#'.$request->validated('kind'));
    }

    public function terms(): View
    {
        abort_unless(config('stocks.enabled'), 404);

        return view('stocks.terms');
    }
}
