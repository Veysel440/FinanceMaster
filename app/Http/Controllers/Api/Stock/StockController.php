<?php

namespace App\Http\Controllers\Api\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreStockForm;
use App\Http\Resources\Stock\StockResource;
use App\Services\Stocks\StockList;
use App\Services\Stocks\StockSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

/** BIST hisselerinde arama (ADR 0077, 0081). Yalnızca izleme: fiyat vermez, alım satım tutmaz. */
class StockController extends Controller
{
    private const PER_PAGE = 50;

    /** Kod ya da adla arar; en yakın eşleşme önce. Arama boşsa bütün liste, kod sırasıyla. Bölüm kapalıysa 404. */
    public function index(Request $request, StockSearch $search, StockList $list): JsonResponse
    {
        abort_unless(config('stocks.enabled'), 404);
        $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $query = trim((string) $request->input('q', ''));
        $page = $request->integer('page', 1);
        $found = $search->find($query);
        $stocks = new LengthAwarePaginator($found->forPage($page, self::PER_PAGE)->values(), $found->count(), self::PER_PAGE, $page);

        return response()->json([
            'data' => StockResource::collection($stocks->items()),
            'meta' => [
                'current_page' => $stocks->currentPage(),
                'last_page' => $stocks->lastPage(),
                'per_page' => $stocks->perPage(),
                'total' => $stocks->total(),
                /** Listenin kaynaktan son alındığı an; hiç alınmadıysa null. */
                'synced_at' => $list->syncedAt()?->toIso8601String(),
                /** Aranan kod listede yoksa eklenebilecek hâli; değilse null. */
                'addable' => StockSearch::addable($query, $found),
            ],
        ]);
    }

    /** Listede olmayan hissenin kodunu ekler. Liste herkese ortaktır: kullanıcı başına günde 10 kod. */
    public function store(StoreStockForm $request, StockList $list): JsonResponse
    {
        $code = (string) $request->validated('code');
        $result = $list->add((int) $request->user()->id, $code);
        if ($result === 'limit') {
            throw ValidationException::withMessages(['code' => __('stocks.add.limit')]);
        }

        return response()->json(['message' => __('stocks.add.'.$result, ['code' => $code])], $result === 'done' ? 201 : 200);
    }
}
