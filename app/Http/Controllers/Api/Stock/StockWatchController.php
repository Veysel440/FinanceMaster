<?php

namespace App\Http\Controllers\Api\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveStockWatchForm;
use App\Http\Resources\Stock\StockWatchResource;
use App\Models\StockWatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Hisse takip listesi (ADR 0097). Adet, fiyat ve tutar tutmaz. Bölüm kapalıysa 404. */
class StockWatchController extends Controller
{
    /** Kod sırasıyla. */
    public function index(Request $request): JsonResponse
    {
        abort_unless(config('stocks.enabled'), 404);
        $watches = StockWatch::with('stock')->where('user_id', $request->user()->id)->get()->sortBy('stock.code')->values();

        return response()->json(['data' => StockWatchResource::collection($watches)]);
    }

    /** Hisse yoksa ekler, varsa notunu değiştirir; `note` gönderilmezse eldeki not kalır. */
    public function save(SaveStockWatchForm $request): JsonResponse
    {
        $code = (string) $request->validated('code');
        $watch = StockWatch::follow((int) $request->user()->id, $code);
        if ($watch === null) {
            throw ValidationException::withMessages(['code' => __('stocks.watch.limit', ['max' => StockWatch::MAX_PER_USER])]);
        }
        if ($request->has('note')) {
            Gate::authorize('update', $watch);
            $watch->update(['note' => $request->validated('note')]);
        }

        return response()->json([
            'message' => __($request->has('note') ? 'stocks.watch.noteSaved' : 'stocks.watch.added', ['code' => $code]),
            'data' => new StockWatchResource($watch),
        ]);
    }

    public function destroy(int $watch): JsonResponse
    {
        abort_unless(config('stocks.enabled'), 404);
        $model = StockWatch::with('stock')->whereKey($watch)->where('user_id', auth()->id())->first();
        if (! $model) {
            return $this->notFound('Takip kaydı bulunamadı.');
        }
        Gate::authorize('delete', $model);
        $model->delete();

        return response()->json(['message' => __('stocks.watch.removed', ['code' => $model->stock->code])]);
    }
}
