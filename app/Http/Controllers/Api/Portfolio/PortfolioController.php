<?php

namespace App\Http\Controllers\Api\Portfolio;

use App\Domain\Market\DecimalText;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portfolio\IndexPortfolioTradeRequest;
use App\Http\Requests\Portfolio\StorePortfolioTradeRequest;
use App\Http\Requests\Portfolio\UpdatePortfolioTradeRequest;
use App\Http\Resources\Portfolio\PortfolioResource;
use App\Http\Resources\Portfolio\PortfolioTradeResource;
use App\Models\PortfolioTrade;
use App\Services\Market\MarketRates;
use App\Services\Portfolio\Portfolio;
use App\Services\Portfolio\PortfolioTrades;
use App\Support\BusinessDate;
use App\View\PortfolioView;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Altın ve döviz portföyü (ADR 0040): eldekiler ve alış/satış kayıtları. */
class PortfolioController extends Controller
{
    public function __construct(private PortfolioTrades $trades, private Portfolio $portfolio) {}

    /**
     * Eldekiler, değeri ve kârı. Değer son bilinen alış fiyatıyladır;
     * `stale` olan varlığın fiyatı güncel değildir ve değeri yaklaşıktır.
     */
    public function overview(Request $request, MarketRates $rates): JsonResponse
    {
        $dates = PortfolioView::dates(BusinessDate::today());
        $assets = $this->portfolio->for((int) $request->user()->id, $dates)['assets'];

        return response()->json(['data' => new PortfolioResource([
            ...PortfolioView::build($assets, array_map(fn (CarbonImmutable $d) => $d->toDateString(), $dates)),
            'rates' => array_column($rates->latest(), null, 'symbol'),
        ])]);
    }

    /** Alış ve satışlar, en yeni önce, 25/sayfa. */
    public function index(IndexPortfolioTradeRequest $request): JsonResponse
    {
        $trades = PortfolioTrade::with('transfer')
            ->where('user_id', $request->user()->id)
            ->when($request->validated('symbol'), fn ($q, $symbol) => $q->where('symbol', $symbol))
            ->orderByDesc('traded_on')->orderByDesc('id')
            ->paginate(25);
        $gains = $this->gains((int) $request->user()->id);
        $trades->each(fn (PortfolioTrade $t) => $t->setAttribute('gain_minor', $gains[$t->id] ?? null));

        return response()->json([
            'data' => PortfolioTradeResource::collection($trades),
            'meta' => [
                'current_page' => $trades->currentPage(),
                'last_page' => $trades->lastPage(),
                'per_page' => $trades->perPage(),
                'total' => $trades->total(),
            ],
        ]);
    }

    /**
     * Eldekinden fazla satış 422 alır. Fiyat gönderilmediyse kullanılan fiyat ve
     * günü `suggested_price` alanındadır, yoksa null. `Idempotency-Key` desteklenir.
     */
    public function store(StorePortfolioTradeRequest $request): JsonResponse
    {
        $trade = $this->trades->create((int) $request->user()->id, $request->trade(), $request->accountId());

        return response()->json([
            'message' => $trade->side === 'sell' ? __('Satış eklendi.') : __('Alış eklendi.'),
            'data' => new PortfolioTradeResource($this->withGain($trade)),
            'suggested_price' => $this->suggested($request),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $trade = $this->find($id);
        if (! $trade) {
            return $this->notFound('Portföy kaydı bulunamadı.');
        }
        Gate::authorize('view', $trade);

        return response()->json(['data' => new PortfolioTradeResource($this->withGain($trade))]);
    }

    /**
     * Gönderilmeyen alan değişmez. Tutar, gün ya da hesap değişirse hesaptaki
     * para da birlikte değişir. `price: null` gönderilirse o günün fiyatı yazılır.
     */
    public function update(UpdatePortfolioTradeRequest $request, int $id): JsonResponse
    {
        $trade = $this->find($id);
        if (! $trade) {
            return $this->notFound('Portföy kaydı bulunamadı.');
        }
        Gate::authorize('update', $trade);

        $this->trades->update($trade, $request->trade(), $request->accountId());

        return response()->json([
            'message' => __('Portföy kaydı güncellendi.'),
            'data' => new PortfolioTradeResource($this->withGain($trade->refresh())),
            'suggested_price' => $this->suggested($request),
        ]);
    }

    /**
     * Kaydı ve hesap hareketini siler. Sonraki bir satışı karşılıksız bırakacaksa
     * ya da hesap arşivdeyse 422.
     *
     * @throws ValidationException
     */
    public function destroy(int $id): JsonResponse
    {
        $trade = $this->find($id);
        if (! $trade) {
            return $this->notFound('Portföy kaydı bulunamadı.');
        }
        Gate::authorize('delete', $trade);

        $this->trades->delete($trade);

        return response()->json(['message' => __('Portföy kaydı silindi.')]);
    }

    /** @return array{price: string, day: string}|null */
    private function suggested(StorePortfolioTradeRequest $request): ?array
    {
        $price = $request->suggestedPrice();

        return $price === null ? null : ['price' => DecimalText::fromScaled($price['price'], 4), 'day' => $price['day']];
    }

    private function withGain(PortfolioTrade $trade): PortfolioTrade
    {
        return $trade->load('transfer')->setAttribute('gain_minor', $this->gains((int) $trade->user_id)[$trade->id] ?? null);
    }

    /** @return array<int, int> Satış kaydı → kârı; saklanmaz, defterden çıkar. */
    private function gains(int $userId): array
    {
        return $this->portfolio->for($userId, [BusinessDate::today()])['gains'];
    }

    /** Başkasına ait kayıt da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?PortfolioTrade
    {
        return PortfolioTrade::with('transfer')->whereKey($id)->where('user_id', auth()->id())->first();
    }
}
