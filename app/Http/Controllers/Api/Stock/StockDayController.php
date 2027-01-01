<?php

namespace App\Http\Controllers\Api\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveStockDayForm;
use App\Http\Resources\Stock\StockDayResource;
use App\Models\StockDay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Kullanıcının yazdığı borsa günleri (ADR 0098). Bölüm kapalıysa 404. */
class StockDayController extends Controller
{
    /** Gün sırasıyla; geçmiş günler de gelir. */
    public function index(Request $request): JsonResponse
    {
        abort_unless(config('stocks.enabled'), 404);

        return response()->json(['data' => StockDayResource::collection(StockDay::where('user_id', $request->user()->id)->orderBy('on_date')->orderBy('id')->get())]);
    }

    /** `Idempotency-Key` desteklenir. */
    public function store(SaveStockDayForm $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        if (StockDay::where('user_id', $userId)->count() >= StockDay::MAX_PER_USER) {
            throw ValidationException::withMessages(['name' => __('stocks.days.limit', ['max' => StockDay::MAX_PER_USER])]);
        }
        $day = StockDay::create([...$request->validated(), 'user_id' => $userId]);

        return response()->json(['message' => __('stocks.days.added'), 'data' => new StockDayResource($day)], 201);
    }

    public function destroy(int $day): JsonResponse
    {
        abort_unless(config('stocks.enabled'), 404);
        $model = StockDay::whereKey($day)->where('user_id', auth()->id())->first();
        if (! $model) {
            return $this->notFound('Borsa günü bulunamadı.');
        }
        Gate::authorize('delete', $model);
        $model->delete();

        return response()->json(['message' => __('stocks.days.removed')]);
    }
}
