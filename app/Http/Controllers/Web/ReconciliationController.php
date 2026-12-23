<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CompleteReconciliationForm;
use App\Http\Requests\Web\StartReconciliationForm;
use App\Models\Account;
use App\Models\Reconciliation;
use App\Services\Reconciliation\Reconciliations;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Banka hesap mutabakatı (ADR 0037): bankadaki bakiye kayıtlarla
 * karşılaştırılır; fark varsa hangi hareketten geldiği aranır.
 */
class ReconciliationController extends Controller
{
    /** Sayfada gösterilen geçmiş mutabakat sayısı. */
    private const HISTORY = 12;

    public function __construct(private Reconciliations $reconciliations) {}

    public function show(int $account): View
    {
        $model = $this->find($account);
        Gate::authorize('view', $model);

        return view('accounts.reconcile', [
            'account' => $model,
            ...$this->reconciliations->state($model),
            'history' => Reconciliation::where('account_id', $model->id)->whereNotNull('completed_at')
                ->orderByDesc('statement_on')->orderByDesc('id')->limit(self::HISTORY)->get(),
            'today' => BusinessDate::today(),
        ]);
    }

    public function start(StartReconciliationForm $request, int $account): RedirectResponse
    {
        $model = $this->find($account);
        Gate::authorize('update', $model);
        $result = $this->reconciliations->start($model, (string) $request->validated('statement_on'), $request->signedMinor($model));

        return $this->back($model, $result->completed_at !== null ? __('reconcile.toast.matched') : null);
    }

    public function complete(CompleteReconciliationForm $request, int $account): RedirectResponse
    {
        $model = $this->find($account);
        Gate::authorize('update', $model);
        $this->reconciliations->complete($model, $request->pending(), $request->fix(), $request->seenGap());

        return $this->back($model, __('reconcile.toast.completed'));
    }

    public function destroy(int $account, int $reconciliation): RedirectResponse
    {
        $model = $this->find($account);
        Gate::authorize('update', $model);
        abort_unless($this->reconciliations->remove($model, $reconciliation), 404);

        return $this->back($model, __('reconcile.toast.removed'));
    }

    private function back(Account $account, ?string $status): RedirectResponse
    {
        $redirect = redirect()->route('accounts.reconcile', $account->id);

        return $status === null ? $redirect : $redirect->with('status', $status);
    }

    /** Arşivdeki ya da başkasının hesabı "yok" görünür. */
    private function find(int $id): Account
    {
        return Account::whereKey($id)->where('user_id', auth()->id())->active()->first() ?? abort(404);
    }
}
