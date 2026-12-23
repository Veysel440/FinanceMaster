<?php

namespace App\Http\Controllers\Web;

use App\Domain\Money\Currency;
use App\Http\Controllers\Controller;
use App\Services\Insights\YearReview;
use App\Support\BusinessDate;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Yıl özeti (ADR 0056). Geçersiz yıl ya da birim bu yıla ve ana birime döner. */
class YearReviewController extends Controller
{
    public function __invoke(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today();
        $years = YearReview::years($userId, $today);
        $year = in_array($request->query('yil'), array_map('strval', $years), true) ? (int) $request->query('yil') : $today->year;
        $asked = $request->query('birim');
        $currency = is_string($asked) && in_array($asked, Currency::codes(), true) ? $asked : (string) $request->user()->currency;

        return view('year.index', [
            'year' => $year,
            'years' => $years,
            'currency' => $currency,
            'today' => $today,
            ...YearReview::build($userId, $currency, $year, $today),
        ]);
    }
}
