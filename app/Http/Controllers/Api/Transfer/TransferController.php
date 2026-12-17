<?php

namespace App\Http\Controllers\Api\Transfer;

use App\Actions\Transfers\CreateTransfer;
use App\Actions\Transfers\DeleteTransfer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transfer\StoreTransferRequest;
use App\Http\Resources\Transfer\TransferResource;
use App\Models\GoalAutosaveRun;
use App\Models\PortfolioTrade;
use App\Models\Transfer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Hesaplar arası transferler. Düzenleme yoktur: yanlış transfer silinip
 * yenisi girilir, ikisi de denetim kaydında kalır.
 */
class TransferController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $transfers = Transfer::with('fromAccount', 'toAccount')
            ->where('user_id', $request->user()->id)
            ->latest('date')->latest('id')
            ->paginate(20);
        // Otomatik birikimden gelen transferler (tek sorgu): silinmez, geri alınır.
        $runs = GoalAutosaveRun::whereIn('transfer_id', $transfers->pluck('id'))->pluck('goal_id', 'transfer_id');
        // Altın ve döviz alış/satışının transferi de tek başına silinmez.
        $trades = PortfolioTrade::whereIn('transfer_id', $transfers->pluck('id'))->pluck('id', 'transfer_id');
        $transfers->each(fn (Transfer $t) => $t->setAttribute('autosave_goal_id', $runs[$t->id] ?? null)->setAttribute('portfolio_trade_id', $trades[$t->id] ?? null));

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

    /** Aynı para birimindeki iki aktif hesap arasında. İsteğe bağlı `Idempotency-Key` başlığı desteklenir. */
    public function store(StoreTransferRequest $request, CreateTransfer $create): JsonResponse
    {
        $transfer = $create->handle($request->user()->id, $request->validated());

        return response()->json([
            'message' => 'Transfer yapıldı.',
            'data' => new TransferResource($transfer->load('fromAccount', 'toAccount')),
        ], 201);
    }

    /** Otomatik birikimin ve portföyün transferi tek başına silinmez: 409 `autosave_linked` (ADR 0032), `portfolio_linked` (ADR 0040). */
    public function destroy(Request $request, int $id, DeleteTransfer $delete): JsonResponse
    {
        $transfer = Transfer::where('user_id', $request->user()->id)->find($id);
        if (! $transfer) {
            return $this->notFound('Transfer bulunamadı.');
        }
        Gate::authorize('delete', $transfer);

        $delete->handle($transfer);

        return response()->json(['message' => 'Transfer silindi.']);
    }
}
