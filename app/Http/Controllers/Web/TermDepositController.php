<?php

namespace App\Http\Controllers\Web;

use App\Domain\Deposit\DepositRules;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CloseTermDepositForm;
use App\Http\Requests\Web\RenewTermDepositForm;
use App\Http\Requests\Web\SaveTermDepositForm;
use App\Models\Account;
use App\Models\TermDeposit;
use App\Services\Debts\DebtCash;
use App\Services\Deposits\TermDeposits;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Vadeli hesaplar (ADR 0095, 0096). */
class TermDepositController extends Controller
{
    public function __construct(private TermDeposits $deposits) {}

    public function index(Request $request): View
    {
        $today = BusinessDate::today()->startOfDay();
        ['open' => $open, 'closed' => $closed] = TermDeposit::listOf((int) $request->user()->id);
        $chosen = fn (string $key) => $request->filled($key) ? $open->firstWhere('id', $request->integer($key)) : null;
        $renewing = $chosen('yenile');
        $renewing = $renewing?->isMature($today) ? $renewing : null;
        $editing = $chosen('duzenle');
        $closing = $chosen('kapat');
        $form = $closing ?? $editing ?? $renewing;
        $guarantee = DepositRules::guarantee($today->year);

        return view('deposits.index', [
            'open' => $open,
            'closed' => $closed,
            'editing' => $editing,
            'closing' => $closing,
            'renewing' => $renewing,
            'accounts' => $this->accounts((int) $request->user()->id, $form, $form !== null && $form === $editing),
            'linked' => $form?->openTransfer?->from_account_id,
            'guarantee' => $guarantee,
            'over' => TermDeposit::overGuarantee($open, $guarantee['limit']),
            'today' => $today,
        ]);
    }

    public function store(SaveTermDepositForm $request): RedirectResponse
    {
        $this->deposits->open((int) $request->user()->id, $request->deposit(), $request->accountId());

        return $this->done('added');
    }

    public function update(SaveTermDepositForm $request, int $deposit): RedirectResponse
    {
        $model = $this->find($deposit, open: true);
        Gate::authorize('update', $model);
        $this->deposits->update($model, $request->deposit(), $request->accountId());

        return $this->done('updated');
    }

    public function renew(RenewTermDepositForm $request, int $deposit): RedirectResponse
    {
        $model = $this->find($deposit, open: true);
        Gate::authorize('update', $model);
        $this->deposits->renew($model, $request->received(), $request->deposit(), $request->accountId());

        return $this->done('renewed');
    }

    public function close(CloseTermDepositForm $request, int $deposit): RedirectResponse
    {
        $model = $this->find($deposit, open: true);
        Gate::authorize('update', $model);
        $this->deposits->close($model, (string) $request->validated('closed_on'), $request->received(), $request->accountId());

        return $this->done('closed');
    }

    /** Yanlış kapatılan hesabı, kapanırken yazılan kayıtları silerek yeniden açar. */
    public function reopen(int $deposit): RedirectResponse
    {
        $model = $this->find($deposit);
        Gate::authorize('update', $model);
        $this->deposits->reopen($model);

        return $this->done('reopened');
    }

    public function destroy(int $deposit): RedirectResponse
    {
        $model = $this->find($deposit);
        Gate::authorize('delete', $model);
        $this->deposits->delete($model);

        return $this->done('deleted');
    }

    /**
     * Paranın çıkabileceği ya da dönebileceği hesaplar. Kapatırken ve yenilerken yalnızca aynı birim;
     * düzeltirken bağlı hesap arşivlenmiş olsa da listededir.
     *
     * @return list<Account>
     */
    private function accounts(int $userId, ?TermDeposit $form, bool $editing): array
    {
        $linked = $editing ? $form?->openTransfer?->from_account_id : null;
        $currency = $editing ? null : $form?->currency;

        return Account::where('user_id', $userId)->orderBy('name')->get()
            ->filter(fn (Account $a) => $a->id === $linked || DebtCash::accepts($a, $currency ?? $a->currency))->values()->all();
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id, bool $open = false): TermDeposit
    {
        return TermDeposit::whereKey($id)->where('user_id', auth()->id())->when($open, fn ($q) => $q->whereNull('closed_on'))->first() ?? abort(404);
    }

    private function done(string $toast): RedirectResponse
    {
        return redirect()->route('deposits.index')->with('status', __('deposit.toast.'.$toast));
    }
}
