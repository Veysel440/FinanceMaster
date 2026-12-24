<?php

namespace App\Http\Controllers\Web;

use App\Actions\Recurring\CancelSubscription;
use App\Actions\Recurring\SaveRecurringRule;
use App\Actions\Recurring\SettleOccurrence;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\Recurring\LinkPaymentRequest;
use App\Http\Requests\Web\UpdateSubscriptionDetailForm;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Models\SubscriptionDetail;
use App\Services\Planning\SubscriptionCenter;
use App\Services\Planning\Subscriptions;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Abonelikler ve faturalar: yıllık yük, fiyat geçmişi, zam uyarısı (ADR 0055), iptal
 * günleri (ADR 0057), kullanım işaretleri, iptaller ve fatura eşleştirme (ADR 0063).
 */
class SubscriptionController extends Controller
{
    public function index(Request $request, SubscriptionCenter $center): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today();

        return view('subscriptions.index', [
            ...$center->build($userId, $today),
            'cancelling' => RecurringRule::query()->cancelBetween($userId, $today, $today->addYears(5))->orderBy('cancel_by')->orderBy('id')->get(),
            'waiting' => RecurringPending::open($userId)->count(),
        ]);
    }

    /** Kuralın tutarını son ödenen fiyata getirir; tutar istekten değil kayıttan okunur. */
    public function applyPrice(int $recurring_rule, SaveRecurringRule $save): RedirectResponse
    {
        $rule = $this->find($recurring_rule);
        foreach (Subscriptions::of($rule->user_id)['items'] as $item) {
            if ($item['rule']->id === $rule->id && $item['raised'] !== null) {
                $save->update($rule, ['amount' => Money::ofMinor($item['raised']['minor'], Currency::from($rule->currency))->toDecimal()]);

                return $this->done('subscriptions.raised.applied', $rule);
            }
        }

        return redirect()->route('subscriptions.index');
    }

    public function updateDetail(UpdateSubscriptionDetailForm $request, int $recurring_rule): RedirectResponse
    {
        $rule = $this->find($recurring_rule);
        SubscriptionDetail::updateOrCreate(['recurring_rule_id' => $rule->id], ['user_id' => $rule->user_id, ...$request->columns()]);

        return $this->done('subscriptions.detail.saved', $rule);
    }

    public function cancel(int $recurring_rule, CancelSubscription $cancel): RedirectResponse
    {
        $rule = $this->find($recurring_rule);
        $cancel->handle($rule);

        return $this->done('subscriptions.cancel.marked', $rule);
    }

    public function restart(int $recurring_rule, SaveRecurringRule $save): RedirectResponse
    {
        $rule = $this->find($recurring_rule);
        $save->update($rule, ['paused' => false]);

        return $this->done('subscriptions.cancelled.restarted', $rule);
    }

    public function link(LinkPaymentRequest $request, int $recurring_rule, SettleOccurrence $settle): RedirectResponse
    {
        $rule = $this->find($recurring_rule);
        try {
            $settle->link($rule->user_id, $rule->id, (string) $request->validated('due_on'), (int) $request->validated('transaction_id'));
        } catch (DomainConflict $e) {
            return redirect()->route('subscriptions.index')->withErrors(['form' => $e->getMessage()]);
        }

        return $this->done('subscriptions.match.linked', $rule);
    }

    private function done(string $message, RecurringRule $rule): RedirectResponse
    {
        return redirect()->route('subscriptions.index')->with('status', __($message, ['name' => $rule->description ?: ($rule->category->name ?? '')]));
    }

    private function find(int $id): RecurringRule
    {
        $rule = RecurringRule::whereKey($id)->where('user_id', auth()->id())->where('type', 'expense')->first() ?? abort(404);
        Gate::authorize('update', $rule);

        return $rule;
    }
}
