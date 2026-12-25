<?php

namespace App\Http\Controllers\Api\Transfer;

use App\Actions\Transfers\CreateTransfer;
use App\Actions\Transfers\DeleteTransfer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transfer\StoreTransferRequest;
use App\Http\Resources\Transfer\TransferResource;
use App\Models\GoalAutosaveRun;
use App\Models\PortfolioTrade;
use App\Models\StockTrade;
use App\Models\Transfer;
use App\Services\Debts\DebtLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Hesaplar arası transferler. Düzenleme yoktur: yanlış transfer silinip
 * yenisi girilir, ikisi de denetim kaydında kalır.
 */
class TransferController extends Controller
{
    public function index(Request $request, DebtLinks $debts): JsonResponse
    {
        $transfers = Transfer::with('fromAccount', 'toAccount')
            ->where('user_id', $request->user()->id)
            ->latest('date')->latest('id')
            ->paginate(20);
        // Otomatik birikimden gelen transferler (tek sorgu): silinmez, geri alınır.
        $runs = GoalAutosaveRun::whereIn('transfer_id', $transfers->pluck('id'))->pluck('goal_id', 'transfer_id');
        // Altın, döviz ve hisse alış/satışının transferi de tek başına silinmez.
        $trades = PortfolioTrade::whereIn('transfer_id', $transfers->pluck('id'))->pluck('id', 'transfer_id');
        $stocks = StockTrade::whereIn('transfer_id', $transfers->pluck('id'))->pluck('id', 'transfer_id');
        // Borç ve kredi ödemelerinin transferi de (ADR 0043).
        $links = $debts->for($transfers->pluck('id')->all());
        $transfers->each(fn (Transfer $t) => $t->setAttribute('autosave_goal_id', $runs[$t->id] ?? null)->setAttribute('portfolio_trade_id', $trades[$t->id] ?? null)
            ->setAttribute('stock_trade_id', $stocks[$t->id] ?? null)
            ->setAttribute('loan_id', ($links[$t->id]['loan'] ?? false) ? $links[$t->id]['id'] : null)
            ->setAttribute('personal_debt_id', ($links[$t->id]['loan'] ?? true) ? null : $links[$t->id]['id']));

        return response()->json([
            'data' => TransferResource::collection($transfers),
            'meta' => [
                'current_page' => $transfers->currentPage(),
                'last_page' => $transfers->lastPage(),
                'per_page' => $transfers->perPage(),
                'total' => $transfers->total(),
            ],
        ]);
    }

    /** İki aktif hesap arasında. Para birimleri farklıysa `to_amount` zorunludur (ADR 0076). İsteğe bağlı `Idempotency-Key` başlığı desteklenir. */
    public function store(StoreTransferRequest $request, CreateTransfer $create): JsonResponse
    {
        $transfer = $create->handle($request->user()->id, $request->validated());

        return response()->json([
            'message' => __('Transfer yapıldı.'),
            'data' => new TransferResource($transfer->load('fromAccount', 'toAccount')),
        ], 201);
    }

    /** Otomatik birikimin ve portföyün transferi tek başına silinmez: 409 `autosave_linked` (ADR 0032), `portfolio_linked` (ADR 0040), `stock_linked` (ADR 0078). */
    public function destroy(Request $request, int $id, DeleteTransfer $delete): JsonResponse
    {
        $transfer = Transfer::where('user_id', $request->user()->id)->find($id);
        if (! $transfer) {
            return $this->notFound('Transfer bulunamadı.');
        }
        Gate::authorize('delete', $transfer);

        $delete->handle($transfer);

        return response()->json(['message' => __('Transfer silindi.')]);
    }
}
