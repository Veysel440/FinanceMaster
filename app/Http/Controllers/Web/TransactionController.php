<?php

namespace App\Http\Controllers\Web;

use App\Actions\Transactions\CreateTransaction;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\ReverseTransaction;
use App\Actions\Transactions\UpdateTransaction;
use App\Exceptions\DomainConflict;
use App\Exceptions\ReversalConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\IndexTransactionRequest;
use App\Http\Requests\Web\RefundTransactionForm;
use App\Http\Requests\Web\StoreTransactionForm;
use App\Http\Requests\Web\UpdateTransactionForm;
use App\Models\Account;
use App\Models\FuelFill;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\Vehicle;
use App\Services\AccountService;
use App\Services\CategoryService;
use App\Services\TransactionService;
use App\Support\BusinessDate;
use App\View\LedgerDays;
use Collator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * İşlem defteri. Filtreler adreste durur (paylaşılabilir, geri tuşu çalışır):
 * q, type, from, to, hesap, kategori, proje. Geçersiz filtre sessizce yok sayılır;
 * liste sayfası hiçbir adres yüzünden hata vermez.
 */
class TransactionController extends Controller
{
    public function __construct(
        private TransactionService $transactions,
        private AccountService $accounts,
        private CategoryService $categories,
    ) {}

    public function index(Request $request): View
    {
        $filters = IndexTransactionRequest::fromAddress($request);
        $page = $this->transactions->getUserTransactions($filters)->withQueryString();
        $filteredAccount = isset($filters['account_id'])
            ? Account::where('user_id', $request->user()->id)->find((int) $filters['account_id'], ['id', 'name'])
            : null;

        return view('transactions.index', [
            'page' => $page,
            'days' => LedgerDays::group($page->items()),
            'filters' => $filters,
            'filtering' => array_intersect_key($filters, array_flip(['q', 'type', 'from', 'to', 'category_id'])) !== [],
            'filteredAccount' => $filteredAccount,
            'filteredProject' => isset($filters['project_id'])
                ? Project::where('user_id', $request->user()->id)->find((int) $filters['project_id'], ['id', 'name'])
                : null,
        ]);
    }

    public function create(Request $request): View
    {
        return view('transactions.form', $this->formData($request, null));
    }

    public function store(StoreTransactionForm $request, CreateTransaction $create): RedirectResponse
    {
        DB::transaction(function () use ($request, $create) {
            $data = $request->transactionData();
            $fuel = $data['type'] === 'expense' ? $request->fuel() : null;
            if ($fuel !== null) {
                // Projesi seçilmeyen yakıt aracın projesine yazılır: aylık maliyet eksik kalmasın.
                $data['project_id'] ??= Project::idFor(Vehicle::with('project')->findOrFail($fuel['vehicle_id'])->project, $data['date']);
            }
            FuelFill::sync($create->handle((int) $request->user()->id, $data), $fuel);
        });

        // "Kaydet, yenisini yaz": aynı forma hesap, tür ve proje korunarak dönülür.
        if ($request->boolean('another')) {
            return redirect()->route('transactions.create', array_filter([
                'hesap' => $request->integer('account_id') ?: null,
                'tur' => $request->string('type')->value(),
                'proje' => $request->integer('project_id') ?: null,
                'arac' => $request->integer('fuel_vehicle_id') ?: null,
                'mutabakat' => $request->integer('mutabakat') ?: null,
            ]))->with('status', __('transactions.toast.added'));
        }

        return $this->done($request)->with('status', __('transactions.toast.added'));
    }

    public function edit(Request $request, int $transaction): View|RedirectResponse
    {
        $model = $this->find($transaction);
        Gate::authorize('update', $model);
        if ($model->isReversal()) {
            return redirect()->route('transactions.index')->withErrors(['form' => ReversalConflict::managed()->getMessage()]);
        }

        return view('transactions.form', $this->formData($request, $model));
    }

    public function update(UpdateTransactionForm $request, int $transaction, UpdateTransaction $update): RedirectResponse
    {
        $model = $this->find($transaction);
        Gate::authorize('update', $model);

        try {
            DB::transaction(function () use ($request, $model, $update) {
                $update->handle($model, $request->transactionData());
                if ($request->has('fuel_vehicle_id') && $model->managedBy() === null) {
                    FuelFill::sync($model, $request->fuel());
                }
            });
        } catch (DomainConflict $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return $this->done($request)->with('status', __('transactions.toast.updated'));
    }

    /** Harcamanın tam ya da kısmi iadesi (ADR 0071). */
    public function refundForm(int $transaction): View|RedirectResponse
    {
        $model = $this->find($transaction);
        Gate::authorize('update', $model);
        if (! $model->isRefundable()) {
            $reason = $model->managedBy() ?? ($model->type === 'expense' && ! $model->isReversal() ? ReversalConflict::exceedsRemaining() : ReversalConflict::notReversible());

            return redirect()->route('transactions.index')->withErrors(['form' => $reason->getMessage()]);
        }

        return view('transactions.refund', [
            'transaction' => $model,
            'remaining' => $model->amount->minor - $model->reversedMinor(),
            'incomes' => ReverseTransaction::incomesFor($model),
            'date' => max(BusinessDate::todayString(), $model->date->toDateString()),
        ]);
    }

    public function refund(RefundTransactionForm $request, int $transaction, ReverseTransaction $reverse): RedirectResponse
    {
        $model = $this->find($transaction);
        Gate::authorize('update', $model);

        try {
            $reverse->refund($model, $request->validated());
        } catch (DomainConflict $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('transactions.index')->with('status', __('İade kaydedildi.'));
    }

    public function destroy(int $transaction, DeleteTransaction $delete): RedirectResponse
    {
        $model = $this->find($transaction);
        Gate::authorize('delete', $model);
        if (($managed = $model->managedBy()) !== null) {
            // Taksit ya da kredi faizi planın parçasıdır; oradan yönetilir.
            return back()->withErrors(['form' => $managed->getMessage()]);
        }

        try {
            $delete->handle($model);
        } catch (DomainConflict $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return back()->with('status', __('transactions.toast.deleted'));
    }

    /** @return array<string, mixed> */
    private function formData(Request $request, ?Transaction $transaction): array
    {
        $userId = (int) $request->user()->id;
        $accounts = $this->accounts->listFor($userId);
        $collator = new Collator(app()->getLocale());
        $categories = $this->categories->getUserCategories()
            ->sort(fn ($a, $b) => ((bool) $a->is_default <=> (bool) $b->is_default) ?: $collator->compare($a->name, $b->name))
            ->values();
        $type = $request->query('tur');
        $fuel = $transaction === null ? null : FuelFill::where('transaction_id', $transaction->id)->first();

        return [
            'transaction' => $transaction,
            'accounts' => $accounts,
            'categories' => $categories,
            'projects' => Project::listOf($userId),
            'fuel' => $fuel,
            'vehicles' => Vehicle::where('user_id', $userId)->where(fn ($q) => $q->whereNull('closed_on')->orWhere('id', $fuel?->vehicle_id))->orderBy('name')->get(['id', 'name']),
            'defaults' => [
                'type' => $transaction !== null ? $transaction->type : (in_array($type, ['income', 'expense'], true) ? $type : 'expense'),
                'account_id' => $transaction !== null ? $transaction->account_id : ($accounts->firstWhere('id', $request->integer('hesap'))->id ?? $accounts->first()?->id),
                'project_id' => $transaction !== null ? $transaction->project_id : ($request->integer('proje') ?: null),
                'vehicle_id' => $transaction !== null ? $fuel?->vehicle_id : ($request->integer('arac') ?: null),
                'date' => $transaction !== null ? $transaction->date->toDateString() : BusinessDate::todayString(),
            ],
        ];
    }

    /** Mutabakattan gelindiyse oraya, yoksa deftere dönülür. Hesabın sahipliğini o sayfa denetler. */
    private function done(Request $request): RedirectResponse
    {
        $account = $request->integer('mutabakat');

        return $account > 0 ? redirect()->route('accounts.reconcile', $account) : redirect()->route('transactions.index');
    }

    private function find(int $id): Transaction
    {
        return $this->transactions->getTransaction($id) ?? abort(404);
    }
}
