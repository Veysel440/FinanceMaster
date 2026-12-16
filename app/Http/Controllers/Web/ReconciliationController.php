<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CompleteReconciliationForm;
use App\Http\Requests\Web\StartReconciliationForm;
use App\Models\Account;
use App\Models\Reconciliation;
use App\Services\Reconciliation\DiscrepancyFinder;
use App\Services\Reconciliation\Reconciliations;
use App\Services\Reconciliation\Suggestion;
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

        $last = $this->reconciliations->last($model);
        $drift = $last === null ? 0 : $this->reconciliations->drift($model, $last);
        $open = $this->reconciliations->open($model);

        $movements = $suggestions = [];
        $book = 0;
        if ($open !== null) {
            $day = $open->statement_on->toDateString();
            $book = $this->reconciliations->bookBalance($model, $day);
            // Onaylı kayıtlar değişmişse şüpheli onlardır: bütün son hareketler listelenir.
            $movements = $this->reconciliations->movements($model, $day, $last, all: $drift !== 0);
            $suggestions = DiscrepancyFinder::find(
                $book - $open->bank_balance_minor, $movements, $last === null ? [] : $this->reconciliations->pendingKeys($last),
            );
            if ($model->type === 'cash') {
                // Cüzdanda "henüz yansımamış" hareket olmaz.
                $suggestions = array_values(array_filter($suggestions, fn (Suggestion $s) => ! $s->isPending()));
            }
        }

        return view('accounts.reconcile', [
            'account' => $model,
            'open' => $open,
            'last' => $last,
            'drift' => $drift,
            'changed' => $drift === 0 ? [] : $this->reconciliations->changedSince($model, $last),
            'waiting' => $last === null ? [] : $this->reconciliations->pendingOf($model, $last),
            'book' => $book,
            'movements' => $movements,
            'suggestions' => $suggestions,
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
        $this->reconciliations->complete($model, $request->pending(), $request->fix(), $request->integer('gap'));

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
