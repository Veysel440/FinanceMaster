<?php

namespace App\Http\Controllers\Web;

use App\Actions\Transfers\CreateTransfer;
use App\Actions\Transfers\DeleteTransfer;
use App\Exceptions\DomainConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreTransferForm;
use App\Models\Transfer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Hesaplar arası transfer. Düzenleme yoktur: yanlış transfer silinip yenisi girilir. */
class TransferController extends Controller
{
    public function store(StoreTransferForm $request, CreateTransfer $create): RedirectResponse
    {
        $create->handle((int) $request->user()->id, $request->validated());

        return redirect()->to(route('accounts.index').'#transferler')->with('status', __('accounts.toast.transferDone'));
    }

    public function destroy(Request $request, int $transfer, DeleteTransfer $delete): RedirectResponse
    {
        $model = Transfer::where('user_id', $request->user()->id)->find($transfer) ?? abort(404);
        Gate::authorize('delete', $model);

        try {
            $delete->handle($model);
        } catch (DomainConflict $e) {
            return redirect()->to(route('accounts.index').'#transferler')->withErrors(['transfer' => __('accounts.transfers.'.match ($e->errorCode) {
                'portfolio_linked' => 'portfolioHint',
                'debt_linked' => 'debtHint',
                'circle_linked' => 'circleHint',
                'deposit_linked' => 'depositHint',
                default => 'autosaveHint',
            })]);
        }

        return redirect()->to(route('accounts.index').'#transferler')->with('status', __('accounts.toast.transferDeleted'));
    }
}
