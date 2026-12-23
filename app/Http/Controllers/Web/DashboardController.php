<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\RecurringPending;
use App\Services\Insights\MonthOverview;
use App\Services\Market\MarketRates;
use App\Services\Planning\CashflowForecast;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Genel bakış: hesaplardaki para, önümüzdeki günlerin tahmini, bu ayın hikâyesi, günlük harita, bütçeler, son kayıtlar, 12 ay. */
class DashboardController extends Controller
{
    /** Tahmin süresi; nakit akışı sayfasının ilk görünümüyle aynı sayı çıkar. */
    public const DAYS = CashflowController::RANGES[0];

    public function __invoke(Request $request, MonthOverview $overview, MarketRates $rates, CashflowForecast $forecast): View
    {
        $user = $request->user();

        return view('dashboard', [
            'o' => $overview->for((int) $user->id, (string) $user->currency),
            // Birim başına ayrı: bugünkü bakiye ve planlananlardan sonraki tahmin.
            'cash' => array_filter($forecast->forecast((int) $user->id, self::DAYS, onlyRules: true), fn (array $f) => $f['has_account']),
            'waiting' => RecurringPending::open((int) $user->id)->count(),
            'firstName' => strtok((string) $user->name, ' ') ?: '',
            'rates' => $rates->headline(),
        ]);
    }
}
