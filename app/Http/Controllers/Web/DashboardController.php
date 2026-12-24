<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\RecurringPending;
use App\Models\Transaction;
use App\Services\Insights\MonthOverview;
use App\Services\Insights\SpendingProfile;
use App\Services\Insights\TodaySummary;
use App\Services\Market\MarketRates;
use App\Services\Planning\CashflowForecast;
use App\Services\Planning\EmergencyFund;
use App\Support\BusinessDate;
use App\Support\SharedReads;
use App\View\InsightText;
use App\View\Privacy;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Genel bakış: hesaplardaki para, önümüzdeki günlerin tahmini, bu ayın hikâyesi, günlük harita, bütçeler, son kayıtlar, 12 ay. */
class DashboardController extends Controller
{
    /** Tahmin süresi, nakit akışı sayfasının ilk görünümü. Buradaki sonuç kart borcu düşülmüş bakiyedir; sayfa ikisini de yazar. */
    public const DAYS = CashflowController::RANGES[0];

    public function __invoke(Request $request, MonthOverview $overview, MarketRates $rates, CashflowForecast $forecast, TodaySummary $summary, SpendingProfile $profile): View
    {
        $user = $request->user();
        $userId = (int) $user->id;

        return view('dashboard', [
            ...SharedReads::block(function () use ($user, $userId, $overview, $forecast, $summary, $profile) {
                $today = BusinessDate::today();
                SharedReads::get('currency:'.$userId, fn () => $user->currency);
                $months = $profile->months($userId, (string) $user->currency, $today->startOfMonth()->subMonths(EmergencyFund::HISTORY_MONTHS), $today);
                $hasAny = SpendingProfile::recorded($months) !== [] || Transaction::where('user_id', $userId)->exists();

                $todaySummary = $hasAny ? $summary->for($user, $months) : null;

                return [
                    // Kaydı olmayan kullanıcı başlangıç adımlarını görür; boş özet hesaplanmaz.
                    'today' => $todaySummary,
                    'insightText' => isset($todaySummary['insight']) ? InsightText::for([$todaySummary['insight']], Privacy::enabled())[$todaySummary['insight']->id] : null,
                    'o' => $overview->for($userId, (string) $user->currency, $months),
                    // Birim başına ayrı: bugünkü bakiye ve planlananlardan sonraki tahmin.
                    'cash' => array_filter($forecast->forecast($userId, self::DAYS, onlyRules: true), fn (array $f) => $f['has_account']),
                    'waiting' => RecurringPending::openOf($userId)->count(),
                ];
            }),
            'firstName' => strtok((string) $user->name, ' ') ?: '',
            'rates' => $rates->headline(),
        ]);
    }
}
