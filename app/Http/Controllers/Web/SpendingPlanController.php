<?php

namespace App\Http\Controllers\Web;

use App\Actions\Planning\SaveSpendingPlanSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\UpdateSpendingPlanForm;
use App\Services\Planning\NextIncome;
use App\Services\Planning\PlanningAccounts;
use App\Services\Planning\SpendingPlan;
use App\Support\BusinessDate;
use App\Support\SharedReads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Harcama planım (ADR 0059): sonraki gelire kadar ne kadar harcanabilir. Birim adreste (?birim=). */
class SpendingPlanController extends Controller
{
    public function index(Request $request, SpendingPlan $plan, PlanningAccounts $accounts, NextIncome $income): View
    {
        $userId = (int) $request->user()->id;
        $currencies = $accounts->currencies($userId, $request->user()->currency);
        $asked = $request->query('birim');
        $currency = is_string($asked) && in_array($asked, $currencies, true) ? $asked : $currencies[0];

        return view('spending-plan.index', SharedReads::block(fn () => [
            'currencies' => $currencies,
            'currency' => $currency,
            'plan' => $plan->for($userId, $currency, BusinessDate::today()),
            'incomeRules' => $income->incomeRules($userId, $currency),
        ]));
    }

    public function update(UpdateSpendingPlanForm $request, SaveSpendingPlanSettings $save): RedirectResponse
    {
        $save->handle((int) $request->user()->id, $request->validated());

        return redirect()->route('spending-plan.index', ['birim' => $request->validated('currency')])->with('status', __('plan.settings.saved'));
    }
}
