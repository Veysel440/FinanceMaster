<?php

namespace App\Http\Controllers\Web;

use App\Domain\Money\Money;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveZakatSettingsForm;
use App\Http\Requests\Web\StoreZakatPaymentForm;
use App\Models\ZakatPayment;
use App\Models\ZakatSetting;
use App\Models\ZakatYear;
use App\Services\AccountService;
use App\Services\Zakat\ZakatBook;
use App\Services\Zakat\ZakatStatement;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Zekât takibi (ADR 0102). */
class ZakatController extends Controller
{
    private const RECENT = 20;

    public function __construct(private ZakatBook $book) {}

    public function index(Request $request, ZakatStatement $statement, AccountService $accounts): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today()->startOfDay();
        $payments = ZakatPayment::with('expense:id,zakat_payment_id,account_id', 'expense.account:id,name')->where('user_id', $userId)->orderByDesc('paid_on')->orderByDesc('id');

        return view('zakat.index', [
            'now' => $statement->for($userId, $today),
            'started' => ZakatSetting::find($userId)?->started_on,
            'dueOn' => ZakatBook::dueOn($userId),
            'remaining' => $this->book->remaining($userId),
            'years' => ZakatYear::where('user_id', $userId)->orderByDesc('due_on')->get(),
            'paymentCount' => $payments->clone()->count(),
            'payments' => $request->boolean('hepsi') ? $payments->get() : $payments->limit(self::RECENT)->get(),
            'accounts' => $accounts->listFor($userId)->where('currency', 'TRY'),
            'today' => $today,
        ]);
    }

    public function settings(SaveZakatSettingsForm $request): RedirectResponse
    {
        $this->book->save((int) $request->user()->id, $request->validated('started_on'), array_values($request->validated('counted', [])), BusinessDate::today()->startOfDay());

        return $this->done('saved');
    }

    public function record(Request $request): RedirectResponse
    {
        return $this->book->record((int) $request->user()->id, BusinessDate::today()->startOfDay())
            ? $this->done('recorded')
            : redirect()->route('zakat.index')->withErrors(['record' => __('zakat.error.record')]);
    }

    public function destroyYear(int $year): RedirectResponse
    {
        $model = ZakatYear::whereKey($year)->where('user_id', auth()->id())->first() ?? abort(404);
        Gate::authorize('delete', $model);
        $model->delete();

        return $this->done('yearDeleted');
    }

    public function pay(StoreZakatPaymentForm $request): RedirectResponse
    {
        $data = $request->validated();
        $this->book->pay((int) $request->user()->id, ['kind' => $data['kind'], 'paid_on' => $data['paid_on'], 'amount_minor' => Money::parseMinor((string) $data['amount']), 'note' => $data['note'] ?? null], $request->filled('account_id') ? $request->integer('account_id') : null);

        return $this->done('paid');
    }

    public function destroyPayment(int $payment): RedirectResponse
    {
        $model = ZakatPayment::whereKey($payment)->where('user_id', auth()->id())->first() ?? abort(404);
        Gate::authorize('delete', $model);
        $this->book->forget($model);

        return $this->done('paymentDeleted');
    }

    private function done(string $toast): RedirectResponse
    {
        return redirect()->route('zakat.index')->with('status', __('zakat.toast.'.$toast));
    }
}
