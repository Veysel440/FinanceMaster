<?php

namespace App\Http\Controllers\Web;

use App\Domain\Money\Currency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\PayDebtForm;
use App\Http\Requests\Web\SaveDebtForm;
use App\Http\Requests\Web\TryPayoffForm;
use App\Models\Account;
use App\Models\Loan;
use App\Models\PersonalDebt;
use App\Services\Debts\LoanPayoff;
use App\Services\Debts\PersonalDebts;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Borçlar (ADR 0043): krediler ve kişilerle borç/alacak. */
class DebtController extends Controller
{
    public function __construct(private PersonalDebts $debts) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $loans = Loan::where('user_id', $user->id)->orderBy('next_due_on')->orderBy('id')->get();
        $debts = PersonalDebt::with('payments')->where('user_id', $user->id)->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderByDesc('opened_on')->orderByDesc('id')->get();
        [$open, $settled] = $debts->partition(fn (PersonalDebt $d) => $d->remaining() > 0);

        // Para birimleri toplanmaz; her birim kendi satırında.
        $totals = [];
        $add = function (string $currency, string $key, int $minor) use (&$totals) {
            $totals[$currency] ??= ['loans' => 0, 'borrowed' => 0, 'lent' => 0, 'monthly' => 0, 'interest' => 0];
            $totals[$currency][$key] += $minor;
        };
        foreach ($loans->filter(fn (Loan $l) => $l->isOpen()) as $loan) {
            $add((string) $loan->currency, 'loans', $loan->remaining());
            $add((string) $loan->currency, 'monthly', $loan->installment_minor);
            $add((string) $loan->currency, 'interest', $loan->schedule()->interestAfter($loan->paid_count));
        }
        foreach ($open as $debt) {
            $add((string) $debt->currency, $debt->direction, $debt->remaining());
        }
        uksort($totals, fn (string $a, string $b) => [$a !== $user->currency, $a] <=> [$b !== $user->currency, $b]);

        return view('debts.index', [
            'totals' => $totals,
            'loans' => $loans->filter(fn (Loan $l) => $l->isOpen())->values(),
            'closedLoans' => $loans->reject(fn (Loan $l) => $l->isOpen())->values(),
            'open' => $open->groupBy('direction'),
            'settled' => $settled->values(),
            'accounts' => $this->accounts((int) $user->id),
            'currencies' => Currency::cases(),
            'currency' => (string) $user->currency,
            'today' => BusinessDate::today(),
        ]);
    }

    public function store(SaveDebtForm $request): RedirectResponse
    {
        $account = $request->validated('account_id');
        $debt = $this->debts->create((int) $request->user()->id, $request->newDebt(), $account === null ? null : (int) $account);

        return redirect()->route('debts.index')->with('status', __('debts.toast.'.$debt->direction));
    }

    public function show(int $debt): View
    {
        $model = $this->find($debt);
        Gate::authorize('view', $model);

        return view('debts.show', [
            'debt' => $model,
            'accounts' => $this->accounts((int) $model->user_id)->where('currency', $model->currency)->values(),
            'today' => BusinessDate::today(),
        ]);
    }

    public function update(SaveDebtForm $request, int $debt): RedirectResponse
    {
        $model = $this->find($debt);
        Gate::authorize('update', $model);
        $this->debts->update($model, $request->details());

        return redirect()->route('debts.show', $model->id)->with('status', __('debts.toast.updated'));
    }

    public function destroy(int $debt): RedirectResponse
    {
        $model = $this->find($debt);
        Gate::authorize('delete', $model);
        $this->debts->delete($model);

        return redirect()->route('debts.index')->with('status', __('debts.toast.deleted'));
    }

    public function pay(PayDebtForm $request, int $debt): RedirectResponse
    {
        $model = $this->find($debt);
        Gate::authorize('update', $model);
        $this->debts->pay($model, $request->minor(), (string) $request->validated('paid_on'), $request->accountId());

        return redirect()->route('debts.show', $model->id)->with('status', __('debts.toast.paid'));
    }

    public function destroyPayment(int $debt, int $payment): RedirectResponse
    {
        $model = $this->find($debt);
        Gate::authorize('update', $model);
        $this->debts->deletePayment($model, $model->payments->firstWhere('id', $payment) ?? abort(404));

        return redirect()->route('debts.show', $model->id)->with('status', __('debts.toast.paymentDeleted'));
    }

    /** "Fazladan ödersem?" Veritabanına yazmaz. */
    public function payoff(Request $request, LoanPayoff $payoff): View|RedirectResponse
    {
        $loans = Loan::where('user_id', $request->user()->id)->whereNotNull('next_due_on')->orderBy('next_due_on')->orderBy('id')->get();
        if ($loans->isEmpty()) {
            return redirect()->route('debts.index');
        }
        $currencies = $loans->pluck('currency')->unique()->values();
        $input = TryPayoffForm::stored($request);
        $chosen = $input === null ? $loans : $loans->where('currency', $input['currency'])->values();

        return view('debts.payoff', [
            'loans' => $loans,
            'currencies' => $currencies,
            'input' => $chosen->isEmpty() ? null : $input,
            'result' => $input === null || $chosen->isEmpty() ? null : $payoff->run($chosen, $input['monthly'], $input['once']),
        ]);
    }

    public function tryPayoff(TryPayoffForm $request): RedirectResponse
    {
        $request->remember();

        return redirect()->route('debts.payoff');
    }

    /** @return Collection<int, Account> Borcun yazılabileceği hesaplar. */
    private function accounts(int $userId): Collection
    {
        return Account::where('user_id', $userId)->active()->where('type', '!=', Account::CREDIT_CARD)->orderBy('id')->get()->toBase();
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): PersonalDebt
    {
        return PersonalDebt::with('payments')->whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}
