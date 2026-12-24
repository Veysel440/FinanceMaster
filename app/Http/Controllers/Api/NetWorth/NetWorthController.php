<?php

namespace App\Http\Controllers\Api\NetWorth;

use App\Http\Controllers\Controller;
use App\Http\Requests\NetWorth\SaveNetWorthValueRequest;
use App\Http\Requests\NetWorth\ShowNetWorthRequest;
use App\Http\Requests\NetWorth\StoreNetWorthItemRequest;
use App\Http\Requests\NetWorth\UpdateNetWorthItemRequest;
use App\Http\Resources\NetWorth\NetWorthItemResource;
use App\Http\Resources\NetWorth\NetWorthResource;
use App\Models\NetWorthItem;
use App\Services\NetWorth\NetWorth;
use App\Services\NetWorth\NetWorthItems;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Net varlık (ADR 0036): bugünkü değer, aylık geçmiş ve elle izlenen kalemler. */
class NetWorthController extends Controller
{
    public function __construct(private NetWorthItems $items) {}

    /**
     * Varlıklar − borçlar, ana para biriminde: bugün, ay sonları ve değişimin
     * nedenleri. Kuru bilinmeyen birimler toplama girmez, `missing_currencies`
     * içinde söylenir.
     */
    public function show(ShowNetWorthRequest $request, NetWorth $netWorth): JsonResponse
    {
        $user = $request->user();
        $currency = (string) $user->currency;
        $months = $request->integer('months', 12);
        $result = $netWorth->for((int) $user->id, $currency, $months);

        return response()->json([
            'data' => new NetWorthResource([...$result, 'stale' => $netWorth->isStale($currency, $result['positions'])], $currency),
            'meta' => ['months' => $months],
        ]);
    }

    /** Elle izlenen kalemler ve son değerleri; kapananlar da gelir. */
    public function items(Request $request): JsonResponse
    {
        $items = NetWorthItem::with('latestValue')->where('user_id', $request->user()->id)->orderBy('id')->get();

        return response()->json(['data' => NetWorthItemResource::collection($items)]);
    }

    /** Kalemi ilk değeriyle ekler. Aynı isteğin tekrarına karşı `Idempotency-Key` desteklenir. */
    public function storeItem(StoreNetWorthItemRequest $request): JsonResponse
    {
        $item = $this->items->create(
            (int) $request->user()->id,
            $request->safe()->only(['name', 'kind', 'currency']),
            (string) $request->validated('valued_on'),
            $request->minor(),
        );

        return response()->json([
            'message' => __('Kalem eklendi.'),
            'data' => $this->resource($item),
        ], 201);
    }

    /** Kalem ve bütün değerleri. */
    public function showItem(int $item): JsonResponse
    {
        $model = $this->find($item);
        if (! $model) {
            return $this->notFound('Kalem bulunamadı.');
        }
        Gate::authorize('view', $model);

        return response()->json(['data' => $this->resource($model)]);
    }

    /** Adını değiştirir, kapatır ya da yeniden açar. Türü ve para birimi değişmez. */
    public function updateItem(UpdateNetWorthItemRequest $request, int $item): JsonResponse
    {
        $model = $this->find($item);
        if (! $model) {
            return $this->notFound('Kalem bulunamadı.');
        }
        Gate::authorize('update', $model);

        $this->items->update($model, $request->safe()->only(['name', 'closed_on']));

        return response()->json([
            'message' => __('Kalem güncellendi.'),
            'data' => $this->resource($model->refresh()),
        ]);
    }

    /** Kalemi bütün değerleriyle siler; geçmişten de çıkar. Satılan ya da biten kalemde `closed_on` yazılmalıdır. */
    public function destroyItem(int $item): JsonResponse
    {
        $model = $this->find($item);
        if (! $model) {
            return $this->notFound('Kalem bulunamadı.');
        }
        Gate::authorize('delete', $model);

        $this->items->delete($model);

        return response()->json(['message' => __('Kalem silindi.')]);
    }

    /** Bir günün değerini yazar; o günün değeri varsa yerine geçer. */
    public function saveValue(SaveNetWorthValueRequest $request, int $item): JsonResponse
    {
        $model = $this->find($item);
        if (! $model) {
            return $this->notFound('Kalem bulunamadı.');
        }
        Gate::authorize('update', $model);

        $this->items->setValue($model, (string) $request->validated('valued_on'), $request->minor());

        return response()->json([
            'message' => __('Değer kaydedildi.'),
            'data' => $this->resource($model),
        ]);
    }

    /** Değeri siler. Kalemin son değeri silinemez (422); kalemin kendisi silinir. */
    public function destroyValue(int $item, int $value): JsonResponse
    {
        $model = $this->find($item);
        if (! $model) {
            return $this->notFound('Kalem bulunamadı.');
        }
        Gate::authorize('update', $model);

        if (! $this->items->deleteValue($model, $value)) {
            return $this->notFound('Değer bulunamadı.');
        }

        return response()->json([
            'message' => __('Değer silindi.'),
            'data' => $this->resource($model),
        ]);
    }

    private function resource(NetWorthItem $item): NetWorthItemResource
    {
        return new NetWorthItemResource($item->load('latestValue', 'values'));
    }

    private function find(int $id): ?NetWorthItem
    {
        return NetWorthItem::whereKey($id)->where('user_id', auth()->id())->first();
    }
}
