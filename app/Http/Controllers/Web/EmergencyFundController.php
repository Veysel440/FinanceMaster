<?php

namespace App\Http\Controllers\Web;

use App\Actions\Planning\CreateEmergencyFundGoal;
use App\Actions\Planning\SaveEmergencyFundSettings;
use App\Exceptions\DomainConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\UpdateEmergencyFundForm;
use App\Services\Planning\EmergencyFund;
use App\Services\Planning\PlanningAccounts;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Acil durum fonum (ADR 0060). Birim adreste (?birim=). */
class EmergencyFundController extends Controller
{
    public function index(Request $request, EmergencyFund $fund, PlanningAccounts $accounts): View
    {
        $userId = (int) $request->user()->id;
        $currencies = $accounts->currencies($userId, $request->user()->currency);
        $asked = $request->query('birim');
        $currency = is_string($asked) && in_array($asked, $currencies, true) ? $asked : $currencies[0];
        $today = BusinessDate::today();

        return view('emergency-fund.index', [
            'currencies' => $currencies,
            'currency' => $currency,
            'fund' => $fund->for($userId, $currency, $today),
            'assets' => $fund->assets($userId, $currency, $today),
            // Hedefler yalnızca ana para birimindedir.
            'canCreateGoal' => $currency === $request->user()->currency,
        ]);
    }

    public function update(UpdateEmergencyFundForm $request, SaveEmergencyFundSettings $save): RedirectResponse
    {
        $save->handle((int) $request->user()->id, $request->validated());

        return redirect()->route('emergency-fund.index', ['birim' => $request->validated('currency')])->with('status', __('fund.settings.saved'));
    }

    public function goal(Request $request, CreateEmergencyFundGoal $create): RedirectResponse
    {
        try {
            $goal = $create->handle($request->user());
        } catch (DomainConflict $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('goals.show', $goal->id)->with('status', __('goals.toast.created'));
    }
}
