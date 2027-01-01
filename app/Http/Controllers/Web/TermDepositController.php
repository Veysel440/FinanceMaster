<?php

namespace App\Http\Controllers\Web;

use App\Domain\Deposit\DepositRules;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CloseTermDepositForm;
use App\Http\Requests\Web\RenewTermDepositForm;
use App\Http\Requests\Web\SaveTermDepositForm;
use App\Models\TermDeposit;
use App\Services\Deposits\TermDeposits;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Vadeli hesaplar (ADR 0095). */
class TermDepositController extends Controller
{
    public function __construct(private TermDeposits $deposits) {}

    public function index(Request $request): View
    {
        $today = BusinessDate::today()->startOfDay();
        ['open' => $open, 'closed' => $closed] = TermDeposit::listOf((int) $request->user()->id);
        $chosen = fn (string $key) => $request->filled($key) ? $open->firstWhere('id', $request->integer($key)) : null;
        $renewing = $chosen('yenile');
        $guarantee = DepositRules::guarantee($today->year);

        return view('deposits.index', [
            'open' => $open,
            'closed' => $closed,
            'editing' => $chosen('duzenle'),
            'closing' => $chosen('kapat'),
            'renewing' => $renewing?->isMature($today) ? $renewing : null,
            'guarantee' => $guarantee,
            'over' => TermDeposit::overGuarantee($open, $guarantee['limit']),
            'today' => $today,
        ]);
    }

    public function store(SaveTermDepositForm $request): RedirectResponse
    {
        TermDeposit::create(['user_id' => $request->user()->id, ...$request->deposit()]);

        return $this->done('added');
    }

    public function update(SaveTermDepositForm $request, int $deposit): RedirectResponse
    {
        $model = $this->find($deposit, open: true);
        Gate::authorize('update', $model);
        $model->update($request->deposit());

        return $this->done('updated');
    }

    public function renew(RenewTermDepositForm $request, int $deposit): RedirectResponse
    {
        $model = $this->find($deposit, open: true);
        Gate::authorize('update', $model);
        $this->deposits->renew($model, $request->received(), $request->deposit());

        return $this->done('renewed');
    }

    public function close(CloseTermDepositForm $request, int $deposit): RedirectResponse
    {
        $model = $this->find($deposit, open: true);
        Gate::authorize('update', $model);
        $this->deposits->close($model, (string) $request->validated('closed_on'), $request->received());

        return $this->done('closed');
    }

    /** Yanlış kapatılan hesabı yeniden açar. */
    public function reopen(int $deposit): RedirectResponse
    {
        $model = $this->find($deposit);
        Gate::authorize('update', $model);
        $model->update(['closed_on' => null, 'received_minor' => null]);

        return $this->done('reopened');
    }

    public function destroy(int $deposit): RedirectResponse
    {
        $model = $this->find($deposit);
        Gate::authorize('delete', $model);
        $model->delete();

        return $this->done('deleted');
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
