<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\PayLoanForm;
use App\Http\Requests\Web\SaveLoanForm;
use App\Models\Account;
use App\Models\Loan;
use App\Models\NetWorthItem;
use App\Models\RecurringRule;
use App\Services\CategoryService;
use App\Services\Debts\Loans;
use App\Services\NetWorth\ItemKind;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Banka kredileri (ADR 0043). */
class LoanController extends Controller
{
    public function __construct(private Loans $loans, private CategoryService $categories) {}

    public function create(): View
    {
        $userId = (int) auth()->id();

        return view('debts.loan-create', [
            ...$this->form($userId),
            'replaceable' => NetWorthItem::where('user_id', $userId)->whereNull('closed_on')
                ->whereIn('kind', [ItemKind::Loan->value, ItemKind::OtherDebt->value])->orderBy('name')->get(),
            'today' => BusinessDate::today(),
        ]);
    }

    public function store(SaveLoanForm $request): RedirectResponse
    {
        $loan = $this->loans->create(
            (int) $request->user()->id, $request->newLoan($request->categoryId($this->categories)),
            $request->optionalId('deposit_account_id'), $request->optionalId('replaces_id'),
        );

        return redirect()->route('loans.show', $loan->id)->with('status', __('debts.toast.loan'));
    }

    public function show(int $loan): View
    {
        $model = $this->find($loan);
        Gate::authorize('view', $model);

        return view('debts.loan', [
            'loan' => $model,
            // Aynı taksit elle de düzenli gider olarak yazıldıysa iki kez sayılır.
            'duplicate' => ! $model->isOpen() ? null : RecurringRule::where('user_id', $model->user_id)->where('type', 'expense')
                ->whereNull('paused_at')->whereNotNull('next_run_on')
                ->where('currency', $model->currency)->where('amount_minor', $model->installment_minor)->first(),
            'today' => BusinessDate::today(),
            ...$this->form((int) $model->user_id, $model),
        ]);
    }

    public function update(SaveLoanForm $request, int $loan): RedirectResponse
    {
        $model = $this->find($loan);
        Gate::authorize('update', $model);
        $this->loans->update($model, $request->details($request->categoryId($this->categories)));

        return redirect()->route('loans.show', $model->id)->with('status', __('debts.toast.updated'));
    }

    public function destroy(Request $request, int $loan): RedirectResponse|View
    {
        $model = $this->find($loan);
        Gate::authorize('delete', $model);
        // Geri alınamaz: tarayıcı onayı (JavaScript) çalışmadıysa onay sayfası gösterilir.
        if (! $request->boolean('_confirmed')) {
            return view('confirm-deletion');
        }
        $this->loans->delete($model);

        return redirect()->route('debts.index')->with('status', __('debts.toast.loanDeleted'));
    }

    public function pay(PayLoanForm $request, int $loan): RedirectResponse
    {
        $model = $this->find($loan);
        Gate::authorize('update', $model);
        $day = (string) $request->validated('paid_on');
        $request->closes()
            ? $this->loans->close($model, $request->minor(), $day)
            : $this->loans->payExtra($model, $request->minor(), $day, $request->effect());

        return redirect()->route('loans.show', $model->id)->with('status', __('debts.toast.'.($request->closes() ? 'closed' : 'extra')));
    }

    public function undo(int $loan): RedirectResponse
    {
        $model = $this->find($loan);
        Gate::authorize('update', $model);
        $this->loans->undo($model);

        return redirect()->route('loans.show', $model->id)->with('status', __('debts.toast.undone'));
    }

    /** @return array<string, mixed> */
    private function form(int $userId, ?Loan $loan = null): array
    {
        return [
            'accounts' => Account::where('user_id', $userId)->where('type', '!=', Account::CREDIT_CARD)
                ->when($loan !== null, fn ($q) => $q->where('currency', $loan?->currency))
                ->orderBy('id')->get()->filter(fn (Account $a) => ! $a->isArchived() || $a->id === $loan?->account_id)->values(),
            'categories' => $this->categories->getUserCategories(),
        ];
    }

    private function find(int $id): Loan
    {
        return Loan::with('payments', 'account', 'category')->whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}
