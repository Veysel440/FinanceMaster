<?php

namespace App\Services\Stocks;

use App\Domain\Stocks\LastPrice;
use App\Domain\Stocks\StockBook;
use App\Domain\Stocks\StockEntry;
use App\Models\StockTrade;
use App\Services\Market\RateHistory;
use App\Services\Portfolio\Asset;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Hisse portföyü (ADR 0078): eldeki adet, maliyet, değer ve kâr. Hiçbiri saklanmaz;
 * işlem, bölünme ve yazılan fiyatlardan tek geçişte çıkar.
 */
final class StockPortfolio
{
    /** Bundan eski fiyat ekranda "eski" diye işaretlenir. */
    public const FRESH_DAYS = 7;

    /** Portföy, net varlık ve acil durum fonunda hissenin anahtarı. */
    public static function symbol(int $stockId): string
    {
        return 'stock:'.$stockId;
    }

    /** Fiyat, verilen günde "eski" mi? */
    public static function isOld(string $pricedOn, CarbonImmutable $today): bool
    {
        return $pricedOn < $today->subDays(self::FRESH_DAYS)->toDateString();
    }

    /**
     * Kaydı olan bütün hisseler (satılıp bitenler dâhil), kod sırasıyla.
     *
     * @param  non-empty-list<CarbonImmutable>  $dates  Artan sırada.
     * @return array{assets: list<Asset>, gains: array<int, int>} gains: satış kaydı → kârı.
     */
    public function for(int $userId, array $dates, ?int $stockId = null): array
    {
        $days = array_map(fn (CarbonImmutable $d) => $d->toDateString(), $dates);
        $entries = $this->entries($userId, end($days), $stockId);
        if ($entries === []) {
            return ['assets' => [], 'gains' => []];
        }
        $prices = $this->closing($userId, array_keys($entries), $days);
        $codes = DB::table('stocks')->whereIn('id', array_keys($entries))->orderBy('code')->pluck('code', 'id');

        $assets = [];
        $gains = [];
        foreach ($codes as $id => $code) {
            $assets[] = $this->asset((int) $id, (string) $code, self::sorted([...$entries[$id], ...$prices[$id] ?? []]), $days, $gains);
        }

        return ['assets' => $assets, 'gains' => $gains];
    }

    /**
     * Hisse → işlemler ve bölünmeler, defter sırasıyla. Yalnızca bölünmesi olan hisse dönmez.
     *
     * @return array<int, non-empty-list<StockEntry>>
     */
    public function entries(int $userId, string $until, ?int $stockId = null, ?int $exceptTrade = null, ?int $exceptEvent = null): array
    {
        $entries = [];
        $trades = StockTrade::query()->where('stock_trades.user_id', $userId)->where('traded_on', '<=', $until)
            ->when($stockId !== null, fn ($q) => $q->where('stock_trades.stock_id', $stockId))
            ->when($exceptTrade !== null, fn ($q) => $q->where('stock_trades.id', '<>', $exceptTrade))
            // Açılışın fiyatı o gün yazılan fiyattır.
            ->leftJoin('stock_prices as p', fn ($j) => $j->on('p.user_id', '=', 'stock_trades.user_id')->on('p.stock_id', '=', 'stock_trades.stock_id')
                ->on('p.day', '=', 'stock_trades.traded_on')->where('stock_trades.side', StockTrade::OPENING))
            ->toBase()->get(['stock_trades.id', 'stock_trades.stock_id', 'side', 'traded_on', 'quantity', 'stock_trades.price', 'cost_minor', 'fee_minor', 'p.price as day_price']);
        foreach ($trades as $t) {
            $entries[(int) $t->stock_id][] = new StockEntry(
                StockTrade::KINDS[$t->side], substr((string) $t->traded_on, 0, 10), (int) $t->id, (int) $t->quantity,
                (int) ($t->price ?? $t->day_price), (int) ($t->cost_minor ?? $t->fee_minor),
            );
        }
        if ($entries === []) {
            return [];
        }

        $events = DB::table('stock_events')->where('user_id', $userId)->whereIn('stock_id', array_keys($entries))->where('split_on', '<=', $until)
            ->when($exceptEvent !== null, fn ($q) => $q->where('id', '<>', $exceptEvent))
            ->get(['id', 'stock_id', 'split_on', 'merge_ratio', 'bonus_ratio']);
        foreach ($events as $e) {
            $entries[(int) $e->stock_id][] = new StockEntry(
                StockEntry::SPLIT, substr((string) $e->split_on, 0, 10), (int) $e->id,
                merge: $e->merge_ratio === null ? null : (int) $e->merge_ratio, bonus: $e->bonus_ratio === null ? null : (int) $e->bonus_ratio,
            );
        }

        return array_map(self::sorted(...), $entries);
    }

    /**
     * Hisse → bir gün geçerli olan son fiyat. Yeni yazılan fiyat bununla karşılaştırılır.
     *
     * @param  int|null  $exceptTrade  Düzenlenen kayıt kendi fiyatıyla karşılaştırılmaz.
     * @param  bool  $overwriting  O günün fiyatı yeniden yazılıyor: eskisi sayılmaz.
     * @param  int|null  $exceptEvent  Günü değişen bölünme eski gününde sayılmaz.
     * @return array<int, LastPrice>
     */
    public function lastPrices(int $userId, string $day, ?int $stockId = null, ?int $exceptTrade = null, bool $overwriting = false, ?int $exceptEvent = null): array
    {
        $entries = $this->entries($userId, $day, $stockId, $exceptTrade, $exceptEvent);
        $typed = $entries === [] ? [] : $this->closing($userId, array_keys($entries), [$overwriting ? CarbonImmutable::parse($day)->subDay()->toDateString() : $day]);
        $last = [];
        foreach ($entries as $id => $own) {
            $price = new LastPrice;
            array_map($price->apply(...), self::sorted([...$own, ...$typed[$id] ?? []]));
            if ($price->day !== '') {
                $last[$id] = $price;
            }
        }

        return $last;
    }

    /** Kaydın birim fiyatı; açılışta o gün yazılan fiyattır. */
    public function priceOf(StockTrade $trade): ?int
    {
        $price = $trade->price ?? DB::table('stock_prices')->where('user_id', $trade->user_id)->where('stock_id', $trade->stock_id)->where('day', $trade->traded_on->toDateString())->value('price');

        return $price === null ? null : (int) $price;
    }

    /**
     * Kullanıcının yazdığı bütün fiyatlar, gün sırasıyla.
     *
     * @return list<StockEntry>
     */
    public function typed(int $userId, int $stockId, string $from = ''): array
    {
        return DB::table('stock_prices')->where('user_id', $userId)->where('stock_id', $stockId)
            ->when($from !== '', fn ($q) => $q->where('day', '>=', $from))->orderBy('day')->get(['day', 'price'])
            ->map(fn ($r) => new StockEntry(StockEntry::PRICE, substr((string) $r->day, 0, 10), price: (int) $r->price))->values()->all();
    }

    /**
     * @param  array<int, StockEntry>  $entries
     * @return ($entries is non-empty-array ? non-empty-list<StockEntry> : list<StockEntry>)
     */
    public static function sorted(array $entries): array
    {
        usort($entries, fn (StockEntry $a, StockEntry $b) => $a->order() <=> $b->order());

        return $entries;
    }

    /**
     * Verilen günlerin her birinde geçerli son yazılmış fiyat. RateHistory::closing ile
     * aynı yöntem: gün başına en büyük gün aranır, aradaki satırlar okunmaz.
     *
     * @param  list<int>  $stockIds
     * @param  non-empty-list<string>  $days
     * @return array<int, list<StockEntry>>
     */
    private function closing(int $userId, array $stockIds, array $days): array
    {
        $last = null;
        foreach ($days as $day) {
            $one = DB::table('stock_prices')->where('user_id', $userId)->where('day', '<=', $day)->groupBy('stock_id')->selectRaw('stock_id, MAX(day) AS day');
            $last = $last === null ? $one : $last->union($one);
        }
        $rows = DB::table('stock_prices AS p')->joinSub($last, 'l', fn ($j) => $j->on('l.stock_id', '=', 'p.stock_id')->on('l.day', '=', 'p.day'))
            ->where('p.user_id', $userId)->whereIn('p.stock_id', $stockIds)->get(['p.stock_id', 'p.day', 'p.price']);

        $prices = [];
        foreach ($rows as $r) {
            $prices[(int) $r->stock_id][] = new StockEntry(StockEntry::PRICE, substr((string) $r->day, 0, 10), price: (int) $r->price);
        }

        return $prices;
    }

    /**
     * @param  list<StockEntry>  $entries
     * @param  non-empty-list<string>  $days
     * @param  array<int, int>  $gains
     */
    private function asset(int $id, string $code, array $entries, array $days, array &$gains): Asset
    {
        $book = new StockBook;
        $quantities = $values = $costs = $realised = $carried = [];
        $exact = true;
        $n = 0;
        foreach ($days as $day) {
            for (; isset($entries[$n]) && $entries[$n]->day <= $day; $n++) {
                $gain = $book->apply($entries[$n]);
                if ($entries[$n]->kind === StockEntry::SELL) {
                    $gains[$entries[$n]->id] = $gain;
                }
            }
            $quantities[] = $book->ledger->quantity;
            $values[] = $book->value();
            $costs[] = $book->ledger->cost;
            $realised[] = $book->ledger->realised;
            $carried[] = $book->carried;
            $exact = $exact && ($book->ledger->quantity === 0 || RateHistory::isNear($book->price->day, $day));
        }

        return new Asset(
            self::symbol($id), $quantities, $values, $costs, $realised,
            ['day' => $book->price->day, 'price' => $book->price->price(), 'market' => false], $exact, $code, $id, $carried,
        );
    }
}
