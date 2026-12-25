<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreAccountForm;
use App\Http\Requests\Web\UpdateAccountForm;
use App\Models\Account;
use App\Models\GoalAutosaveRun;
use App\Models\PortfolioTrade;
use App\Models\Reconciliation;
use App\Models\StockTrade;
use App\Models\Transfer;
use App\Services\AccountService;
use App\Services\Debts\DebtLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Hesaplar ve transferler sayfası. Bakiyeler saklanmaz; AccountService her
 * istekte hareketlerden hesaplar (kaynak başına tek sorgu).
 */
class AccountController extends Controller
{
    /** Sayfada gösterilen son transfer sayısı. */
    private const RECENT_TRANSFERS = 20;

    public function __construct(private AccountService $accounts) {}

    public function index(Request $request, DebtLinks $debts): View
    {
        $userId = (int) $request->user()->id;
        $all = $this->accounts->listFor($userId, includeArchived: true);
        [$archived, $active] = $all->partition(fn (Account $a) => $a->archived_at !== null);

        // Para birimi başına toplam bakiye: farklı birimler toplanmaz.
        $totals = [];
        foreach ($active as $account) {
            $code = $account->balance->currency->value;
            $totals[$code] = ($totals[$code] ?? 0) + $account->balance->minor;
        }

        $transfers = Transfer::with('fromAccount:id,name', 'toAccount:id,name')
            ->where('user_id', $userId)
            ->latest('date')->latest('id')
            ->limit(self::RECENT_TRANSFERS)
            ->get();
        // Otomatik birikimin transferleri silinmez, hedeften geri alınır (ADR 0032).
        $autosave = GoalAutosaveRun::whereIn('transfer_id', $transfers->modelKeys())->pluck('goal_id', 'transfer_id');

        return view('accounts.index', [
            'active' => $active->values(),
            'archived' => $archived->values(),
            'totals' => $totals,
            'transfers' => $transfers,
            'autosave' => $autosave,
            'portfolio' => PortfolioTrade::whereIn('transfer_id', $transfers->modelKeys())->pluck('id', 'transfer_id'),
            'stocks' => StockTrade::whereIn('transfer_id', $transfers->modelKeys())->pluck('id', 'transfer_id'),
            'debts' => $debts->for($transfers->modelKeys()),
            'reconciling' => Reconciliation::where('user_id', $userId)->whereNull('completed_at')->pluck('id', 'account_id'),
            'reconciled' => Reconciliation::where('user_id', $userId)->whereNotNull('completed_at')
                ->groupBy('account_id')->selectRaw('account_id, MAX(statement_on) AS day')->toBase()->pluck('day', 'account_id'),
            'editing' => $active->firstWhere('id', $request->integer('duzenle')),
            'defaultCurrency' => (string) $request->user()->currency,
        ]);
    }

    public function store(StoreAccountForm $request): RedirectResponse
    {
        $this->accounts->create((int) $request->user()->id, $request->validated());

        return redirect()->route('accounts.index')->with('status', __('accounts.toast.accountCreated'));
    }

    public function update(UpdateAccountForm $request, int $account): RedirectResponse
    {
        $model = $this->find($request, $account);
        Gate::authorize('update', $model);

        $this->accounts->update($model, $request->validated());

        return redirect()->route('accounts.index')->with('status', __('accounts.toast.accountUpdated'));
    }

    public function destroy(Request $request, int $account): RedirectResponse
    {
        $model = $this->find($request, $account);
        Gate::authorize('delete', $model);

        $result = $this->accounts->remove($model);

        return redirect()->route('accounts.index')->with('status', $result === 'archived'
            ? __('web.accounts.archived', ['name' => $model->name])
            : __('web.accounts.deleted', ['name' => $model->name]));
    }

    public function restore(Request $request, int $account): RedirectResponse
    {
        $model = $this->find($request, $account);
        Gate::authorize('update', $model);

        $this->accounts->restore($model);

        return redirect()->route('accounts.index')->with('status', __('accounts.toast.accountRestored', ['name' => $model->name]));
    }

    private function find(Request $request, int $id): Account
    {
        return $this->accounts->findFor((int) $request->user()->id, $id) ?? abort(404);
    }
}
