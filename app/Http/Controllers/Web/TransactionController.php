<?php

namespace App\Http\Controllers\Web;

use App\Actions\Transactions\CreateTransaction;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\UpdateTransaction;
use App\Exceptions\DomainConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\IndexTransactionRequest;
use App\Http\Requests\Web\StoreTransactionForm;
use App\Http\Requests\Web\UpdateTransactionForm;
use App\Models\Account;
use App\Models\Project;
use App\Models\Transaction;
use App\Services\AccountService;
use App\Services\CategoryService;
use App\Services\TransactionService;
use App\Support\BusinessDate;
use App\View\LedgerDays;
use Collator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * İşlem defteri. Filtreler adreste durur (paylaşılabilir, geri tuşu çalışır):
 * q, type, from, to, hesap, kategori, proje. Geçersiz filtre sessizce yok sayılır;
 * liste sayfası hiçbir adres yüzünden hata vermez.
 */
class TransactionController extends Controller
{
    /** Adres parametresi => API filtre adı; sıra önemli ("to", "from"a bakar). */
    private const FILTERS = ['q' => 'q', 'type' => 'type', 'from' => 'from', 'to' => 'to', 'hesap' => 'account_id', 'kategori' => 'category_id', 'proje' => 'project_id'];

    public function __construct(
        private TransactionService $transactions,
        private AccountService $accounts,
        private CategoryService $categories,
    ) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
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
        $create->handle((int) $request->user()->id, $request->validated());

        // "Kaydet, yenisini yaz": aynı forma hesap, tür ve proje korunarak dönülür.
        if ($request->boolean('another')) {
            return redirect()->route('transactions.create', array_filter([
                'hesap' => $request->integer('account_id') ?: null,
                'tur' => $request->string('type')->value(),
                'proje' => $request->integer('project_id') ?: null,
                'mutabakat' => $request->integer('mutabakat') ?: null,
            ]))->with('status', __('transactions.toast.added'));
        }

        return $this->done($request)->with('status', __('transactions.toast.added'));
    }

    public function edit(Request $request, int $transaction): View
    {
        $model = $this->find($transaction);
        Gate::authorize('update', $model);

        return view('transactions.form', $this->formData($request, $model));
    }

    public function update(UpdateTransactionForm $request, int $transaction, UpdateTransaction $update): RedirectResponse
    {
        $model = $this->find($transaction);
        Gate::authorize('update', $model);

        try {
            $update->handle($model, $request->validated());
        } catch (DomainConflict $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return $this->done($request)->with('status', __('transactions.toast.updated'));
    }

    public function destroy(int $transaction, DeleteTransaction $delete): RedirectResponse
    {
        $model = $this->find($transaction);
        Gate::authorize('delete', $model);
        if (($managed = $model->managedBy()) !== null) {
            // Taksit ya da kredi faizi planın parçasıdır; oradan yönetilir.
            return back()->withErrors(['form' => $managed->getMessage()]);
        }

        $delete->handle($model);

        return back()->with('status', __('transactions.toast.deleted'));
    }

    /**
     * Her filtre API'nin kuralıyla tek tek denetlenir; geçmeyen düşer,
     * diğerleri çalışmaya devam eder.
     *
     * @return array{type?: string, category_id?: string, account_id?: string, project_id?: string, q?: string, from?: string, to?: string}
     */
    private function filters(Request $request): array
    {
        $rules = (new IndexTransactionRequest)->rules();
        $valid = [];
        foreach (self::FILTERS as $param => $key) {
            $value = $request->query($param);
            if (! is_string($value) || ($value = trim($value)) === '') {
                continue;
            }
            if (Validator::make([$key => $value] + $valid, [$key => $rules[$key]])->passes()) {
                $valid[$key] = $value;
            }
        }

        return $valid;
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

        return [
            'transaction' => $transaction,
            'accounts' => $accounts,
            'categories' => $categories,
            'projects' => Project::listOf($userId),
            'defaults' => [
                'type' => $transaction !== null ? $transaction->type : (in_array($type, ['income', 'expense'], true) ? $type : 'expense'),
                'account_id' => $transaction !== null ? $transaction->account_id : ($accounts->firstWhere('id', $request->integer('hesap'))->id ?? $accounts->first()?->id),
                'project_id' => $transaction !== null ? $transaction->project_id : ($request->integer('proje') ?: null),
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
