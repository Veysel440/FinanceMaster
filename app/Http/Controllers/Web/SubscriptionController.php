<?php

namespace App\Http\Controllers\Web;

use App\Actions\Recurring\SaveRecurringRule;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Controllers\Controller;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Services\Planning\Subscriptions;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Abonelikler ve faturalar (ADR 0055): yıllık yük, fiyat geçmişi, zam uyarısı, iptal günleri (ADR 0057). */
class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today();

        return view('subscriptions.index', [
            ...Subscriptions::of($userId),
            'cancelling' => RecurringRule::query()->cancelBetween($userId, $today, $today->addYears(5))->orderBy('cancel_by')->orderBy('id')->get(),
            'waiting' => RecurringPending::open($userId)->count(),
        ]);
    }

    /** Kuralın tutarını son ödenen fiyata getirir; tutar istekten değil kayıttan okunur. */
    public function applyPrice(int $recurring_rule, SaveRecurringRule $save): RedirectResponse
    {
        $rule = RecurringRule::whereKey($recurring_rule)->where('user_id', auth()->id())->first() ?? abort(404);
        Gate::authorize('update', $rule);
        foreach (Subscriptions::of($rule->user_id)['items'] as $item) {
            if ($item['rule']->id === $rule->id && $item['raised'] !== null) {
                $save->update($rule, ['amount' => Money::ofMinor($item['raised']['minor'], Currency::from($rule->currency))->toDecimal()]);

                return redirect()->route('subscriptions.index')->with('status', __('subscriptions.raised.applied', ['name' => $rule->description ?: ($rule->category->name ?? '')]));
            }
        }

        return redirect()->route('subscriptions.index');
    }
}
