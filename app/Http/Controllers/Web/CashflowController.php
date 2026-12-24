<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Cards\CashLine;
use App\Support\BusinessDate;
use App\View\ForecastChart;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Nakit akışı: seçilen para biriminde bakiye tahmini (beklenen çizgi ve olası
 * aralık), güvenli harcama payı, ilk eksi gün ve planlanan kalemler. Süre
 * (?gun=30|60|90) ve birim (?birim=) adreste; geçersiz değer varsayılana düşer.
 */
class CashflowController extends Controller
{
    public const RANGES = [30, 60, 90];

    public function __invoke(Request $request, CashLine $line): View
    {
        $days = in_array((int) $request->query('gun'), self::RANGES, true) ? (int) $request->query('gun') : self::RANGES[0];
        $all = $line->forecasts((int) $request->user()->id, $days, BusinessDate::today());

        $byCurrency = array_column($all, null, 'currency');
        $asked = $request->query('birim');
        $currency = is_string($asked) && isset($byCurrency[$asked]) ? $asked
            : (isset($byCurrency[$request->user()->currency]) ? (string) $request->user()->currency : array_key_first($byCurrency));
        $current = $currency !== null ? $byCurrency[$currency] : null;

        return view('cashflow.index', [
            'days' => $days,
            'currencies' => array_keys($byCurrency),
            'currency' => $currency,
            'forecast' => $current,
            'chart' => ForecastChart::build($current['points'] ?? [], $current['card_debt_after_minor'] ?? 0),
        ]);
    }
}
