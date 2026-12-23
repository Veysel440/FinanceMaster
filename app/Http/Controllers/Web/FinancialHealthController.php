<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Health\FinancialHealth;
use App\Services\Health\HealthHistory;
use App\Support\BusinessDate;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Finansal sağlığım (ADR 0061): ana para birimindeki puan, bileşenleri ve kayıtlı geçmişi. */
class FinancialHealthController extends Controller
{
    /** Bileşenin düzeltileceği sayfa. */
    public const LINKS = [
        'cash_flow' => 'cashflow.index', 'debt_load' => 'debts.index', 'emergency_fund' => 'emergency-fund.index',
        'savings_rate' => 'spending-plan.index', 'budget_discipline' => 'budgets.index', 'payment_regularity' => 'calendar.index',
    ];

    public function __invoke(Request $request, FinancialHealth $health, HealthHistory $history): View
    {
        $userId = (int) $request->user()->id;
        $currency = (string) ($request->user()->currency ?: 'TRY');
        $today = BusinessDate::today();
        $h = $health->for($userId, $currency, $today);
        $past = $history->for($userId, $currency, $today);

        return view('financial-health.index', ['h' => $h, 'history' => $past, 'changes' => HealthHistory::changes($past, $h['score'], $today)]);
    }
}
