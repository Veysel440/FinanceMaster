<?php

namespace App\Services\Stocks;

use App\Domain\Portfolio\Oversold;
use App\Domain\Stocks\LastPrice;
use App\Domain\Stocks\RightsRefused;
use App\Domain\Stocks\StockBook;
use App\Domain\Stocks\StockEntry;
use App\Domain\Stocks\StockLimit;
use App\Models\Account;
use App\Models\Stock;
use App\Models\StockEvent;
use App\Models\StockTrade;
use App\Services\AuditLogger;
use App\Services\Portfolio\Asset;
use App\Services\Portfolio\TradeTransfers;
use App\Support\BusinessDate;
use App\View\AssetText;
use App\View\Privacy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hisse kayıtları (ADR 0078): açılış, alış, satış, bedelli hakkı, bölünme ve yazılan fiyat.
 *
 * Her yazma önce hesabı, sonra kullanıcıyı kilitler ve hissenin bütün defterini
 * baştan yürütür: eldekinden fazla satış, olmayan hak ya da sınırı aşan bir sonuç çıkarsa
 * değişikliğin tamamı geri alınır. Böylece okunan defter her zaman geçerlidir.
 *
 * @phpstan-type TradeData array{side: 'opening'|'buy'|'sell'|'rights_buy'|'rights_sell', traded_on: string, quantity: int, price: int, cost_minor: int|null, fee_minor: int, note: string|null}
 * @phpstan-type EventData array{split_on: string, merge_ratio: int|null, bonus_ratio: int|null, rights_ratio?: int|null, rights_price?: int|null, rights_until?: string|null}
 */
final class StockTrades
{
    /** Kilitlenmede (deadlock) yeniden deneme. */
    private const ATTEMPTS = 3;

    /**
     * Kullanıcı başına yazılmış fiyat.
     * shortcut: yüz hisseyi her gün yazan biri dört yılda dolar; otomatik fiyat gelirse eski günler seyreltilir.
     */
    public const MAX_PRICES = 100_000;

    public function __construct(
        private StockPortfolio $portfolio,
        private AuditLogger $audit,
        private TradeTransfers $transfers,
    ) {}

    /** @param  TradeData  $data */
    public function create(int $userId, Stock $stock, array $data, ?int $accountId): StockTrade
    {
        return DB::transaction(function () use ($userId, $stock, $data, $accountId) {
            $accounts = $this->transfers->lock($userId, [$accountId]);
            if (StockTrade::where('user_id', $userId)->count() >= StockTrade::MAX_PER_USER) {
                throw ValidationException::withMessages(['form' => __('portfolio.error.limit', ['max' => StockTrade::MAX_PER_USER])]);
            }

            $trade = new StockTrade([...$this->columns($data), 'user_id' => $userId, 'stock_id' => $stock->id]);
            $trade->transfer_id = $this->openTransfer($trade, $stock, $accountId, $accounts);
            $trade->save();
            $this->writeOpeningPrice($trade, $data['price']);
            $this->check($userId, $stock->id, 'quantity');
            $this->audit->created('stock_trade', $trade);

            return $trade;
        }, self::ATTEMPTS);
    }

    /**
     * Kaydın türü ve hissesi değişmez.
     *
     * @param  TradeData  $data
     */
    public function update(StockTrade $trade, array $data, ?int $accountId): void
    {
        DB::transaction(function () use ($trade, $data, $accountId) {
            [$locked, $accounts] = $this->lockTrade($trade, $accountId);
            $before = $this->audit->snapshot($locked);
            $oldDay = $locked->traded_on->toDateString();
            $cash = fn (?int $account) => [$account, $locked->cash(), $locked->traded_on->toDateString()];
            $old = $cash($locked->accountId());
            $locked->fill($this->columns($data));

            // Parası değişmeyen kaydın (not düzeltme gibi) transferine dokunulmaz.
            if ($old !== $cash($accountId)) {
                $transfer = $locked->transfer;
                $locked->transfer_id = $this->openTransfer($locked, $locked->stock()->firstOrFail(), $accountId, $accounts);
                $locked->save();
                $this->transfers->close($transfer, $accounts);
            }
            $locked->save();
            if ($oldDay !== $data['traded_on']) {
                $this->dropOpeningPrice($locked, $oldDay);
            }
            $this->writeOpeningPrice($locked, $data['price']);
            $this->check((int) $locked->user_id, $locked->stock_id, 'quantity');
            $this->audit->updated('stock_trade', $locked, $before);
        }, self::ATTEMPTS);
    }

    public function delete(StockTrade $trade): void
    {
        DB::transaction(function () use ($trade) {
            [$locked, $accounts] = $this->lockTrade($trade, null);
            $before = $this->audit->snapshot($locked);
            $transfer = $locked->transfer;
            $locked->delete();
            $this->transfers->close($transfer, $accounts);
            $this->dropOpeningPrice($locked, $locked->traded_on->toDateString());
            $this->check((int) $locked->user_id, $locked->stock_id, 'form');
            $this->audit->deleted('stock_trade', $locked, $before);
        }, self::ATTEMPTS);
    }

    /**
     * Bölünmeyi ekler ya da değiştirir.
     *
     * @param  EventData  $data
     * @param  list<string>  $oldPrices  Kullanıcının "bölünmeden önceki fiyat" dediği günler: fiyatları bölünmüş hâliyle değiştirilir.
     */
    public function saveEvent(int $userId, Stock $stock, ?StockEvent $event, array $data, array $oldPrices = []): StockEvent
    {
        return DB::transaction(function () use ($userId, $stock, $event, $data, $oldPrices) {
            $this->transfers->lock($userId, []);
            $locked = $event === null ? null : StockEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($locked === null && StockEvent::where('user_id', $userId)->count() >= StockEvent::MAX_PER_USER) {
                throw ValidationException::withMessages(['form' => __('portfolio.error.limit', ['max' => StockEvent::MAX_PER_USER])]);
            }
            $others = StockEvent::where('user_id', $userId)->where('stock_id', $stock->id)->when($locked !== null, fn ($q) => $q->whereKeyNot($locked->id));
            if ((clone $others)->where('split_on', $data['split_on'])->exists()) {
                throw ValidationException::withMessages(['split_on' => __('stocks.error.sameDay')]);
            }
            if ($this->heldBefore($userId, $stock->id, $data['split_on']) === 0) {
                throw ValidationException::withMessages(['split_on' => __('stocks.error.notHeld')]);
            }

            foreach ($this->pricesBeforeSplit($userId, $stock->id, $data, $locked?->id) as $old) {
                if (in_array($old->day, $oldPrices, true)) {
                    $price = intdiv(LastPrice::split($old->price * 1000, (new StockEvent($data))->toEntry()) + 500, 1000);
                    $this->writePrices($userId, $old->day, [$stock->id => max(1, $price)]);
                }
            }

            $before = $locked === null ? [] : $this->audit->snapshot($locked);
            $saved = $locked ?? new StockEvent(['user_id' => $userId, 'stock_id' => $stock->id]);
            $saved->fill($data)->save();
            $this->check($userId, $stock->id, 'form');
            if ($locked === null) {
                $this->audit->created('stock_event', $saved);
            } else {
                $this->audit->updated('stock_event', $saved, $before);
            }

            return $saved;
        }, self::ATTEMPTS);
    }

    public function deleteEvent(StockEvent $event): void
    {
        DB::transaction(function () use ($event) {
            $this->transfers->lock((int) $event->user_id, []);
            $locked = StockEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($locked);
            $locked->delete();
            $this->check((int) $locked->user_id, $locked->stock_id, 'form');
            $this->audit->deleted('stock_event', $locked, $before);
        }, self::ATTEMPTS);
    }

    /**
     * Bölünme kaydedilirse ne olur? Kayıt gerçekten yapılır, sonuç okunur ve geri alınır:
     * önizleme ile kayıt aynı kurallardan geçer.
     *
     * @param  EventData  $data
     * @param  list<string>|null  $oldPrices  null: henüz sorulmadı, eski görünenlerin hepsi işaretli.
     * @return array{before: Asset, after: Asset, old: list<array{day: string, price: int, checked: bool}>}
     */
    public function previewEvent(int $userId, Stock $stock, ?StockEvent $event, array $data, ?array $oldPrices): array
    {
        $now = fn (): Asset => $this->portfolio->for($userId, [BusinessDate::today()], $stock->id)['assets'][0]
            ?? throw ValidationException::withMessages(['split_on' => __('stocks.error.notHeld')]);
        $old = array_map(fn (StockEntry $e) => ['day' => $e->day, 'price' => $e->price, 'checked' => $oldPrices === null || in_array($e->day, $oldPrices, true)], $this->pricesBeforeSplit($userId, $stock->id, $data, $event?->id));
        $before = $now();

        DB::beginTransaction();
        try {
            $this->saveEvent($userId, $stock, $event, $data, array_column(array_filter($old, fn (array $o) => $o['checked']), 'day'));
            $after = $now();
        } finally {
            DB::rollBack();
        }

        return ['before' => $before, 'after' => $after, 'old' => $old];
    }

    /**
     * Elle yazılan fiyatlar; aynı günün öncekini ezer. Yalnızca kaydı olan hisselere yazılır.
     *
     * @param  non-empty-array<int, int>  $prices  Hisse → TL'nin on binde biri.
     */
    public function savePrices(int $userId, string $day, array $prices): void
    {
        ksort($prices);
        DB::transaction(function () use ($userId, $day, $prices) {
            $this->transfers->lock($userId, []);
            $known = StockTrade::where('user_id', $userId)->whereIn('stock_id', array_keys($prices))->distinct()->pluck('stock_id')->all();
            if (count($known) !== count($prices)) {
                throw ValidationException::withMessages(['form' => __('stocks.error.noRecord')]);
            }
            $this->writePrices($userId, $day, $prices);
            foreach (array_keys($prices) as $stockId) {
                $this->check($userId, $stockId, 'form');
            }
        }, self::ATTEMPTS);
    }

    /**
     * Yazılan fiyat, o günün bilinen son fiyatından beşte birden çok sapıyorsa o fiyat;
     * sapmıyorsa ya da bilinen fiyat yoksa null. Sapma çoğu zaman kaydedilmemiş bir bölünmedir.
     */
    public static function jump(int $price, ?LastPrice $last): ?LastPrice
    {
        if ($last === null) {
            return null;
        }
        $new = $price * 1000;

        return $new * 5 > $last->fine * 6 || $new * 5 < $last->fine * 4 ? $last : null;
    }

    /**
     * @param  TradeData  $data
     * @return array<string, mixed>
     */
    private function columns(array $data): array
    {
        return $data['side'] === StockTrade::OPENING ? [...$data, 'price' => null, 'fee_minor' => 0] : [...$data, 'cost_minor' => null];
    }

    /** @return array{0: StockTrade, 1: array<int, Account>} */
    private function lockTrade(StockTrade $trade, ?int $accountId): array
    {
        // Hesaplar kayıttan önce kilitlendiği için bağ kilitsiz okunur, kilit altında doğrulanır.
        $linked = StockTrade::with('transfer')->whereKey($trade->id)->firstOrFail();
        $accounts = $this->transfers->lock((int) $linked->user_id, [$linked->accountId(), $accountId]);
        $locked = StockTrade::whereKey($trade->id)->lockForUpdate()->firstOrFail();
        if ($locked->transfer_id !== $linked->transfer_id) {
            throw ValidationException::withMessages(['form' => __('portfolio.error.changed')]);
        }

        return [$locked, $accounts];
    }

    /** @param  array<int, Account>  $accounts  Kilitli hesaplar. */
    private function openTransfer(StockTrade $trade, Stock $stock, ?int $accountId, array $accounts): ?int
    {
        // Açılışta para hareketi yoktur: hisse takipten önce alınmıştır.
        return $trade->side === StockTrade::OPENING ? null : $this->transfers->open(
            (int) $trade->user_id, $trade->cash(), $trade->traded_on->toDateString(),
            __('portfolio.transfer.'.$trade->side, ['asset' => $stock->code]), $accountId, $accounts,
        );
    }

    private function writeOpeningPrice(StockTrade $trade, int $price): void
    {
        if ($trade->side === StockTrade::OPENING) {
            $this->writePrices((int) $trade->user_id, $trade->traded_on->toDateString(), [$trade->stock_id => $price]);
        }
    }

    /** Açılışın fiyatı kaydıyla gider: yanlış girilip silinen fiyat değeri bozmasın. O gün başka açılış varsa onundur. */
    private function dropOpeningPrice(StockTrade $trade, string $day): void
    {
        $own = ['user_id' => $trade->user_id, 'stock_id' => $trade->stock_id];
        if ($trade->side === StockTrade::OPENING && ! StockTrade::where($own)->where('side', StockTrade::OPENING)->where('traded_on', $day)->exists()) {
            DB::table('stock_prices')->where($own)->where('day', $day)->delete();
        }
    }

    /** @param  non-empty-array<int, int>  $prices  Hisse sırasıyla; çağıran kullanıcıyı kilitlemiştir. */
    private function writePrices(int $userId, string $day, array $prices): void
    {
        if (DB::table('stock_prices')->where('user_id', $userId)->count() + count($prices) > self::MAX_PRICES) {
            throw ValidationException::withMessages(['form' => __('stocks.error.priceLimit')]);
        }
        $rows = array_map(fn (int $id, int $price) => ['user_id' => $userId, 'stock_id' => $id, 'day' => $day, 'price' => $price], array_keys($prices), $prices);
        DB::table('stock_prices')->upsert($rows, ['user_id', 'stock_id', 'day'], ['price']);
    }

    /** Bölünmenin uygulanacağı adet: o günden önceki son durum. */
    private function heldBefore(int $userId, int $stockId, string $day): int
    {
        $assets = $this->portfolio->for($userId, [CarbonImmutable::parse($day)->subDay()], $stockId)['assets'];

        return $assets === [] ? 0 : $assets[0]->quantity();
    }

    /**
     * Bölünme gününden başlayarak, bölünmüş fiyattan çok eski fiyata yakın yazılmış günler.
     * İlk uymayan günde durur: sonrası zaten yeni fiyattır.
     *
     * @param  EventData  $data
     * @return list<StockEntry>
     */
    private function pricesBeforeSplit(int $userId, int $stockId, array $data, ?int $eventId): array
    {
        $day = CarbonImmutable::parse($data['split_on'])->subDay()->toDateString();
        $before = $this->portfolio->lastPrices($userId, $day, $stockId, exceptEvent: $eventId)[$stockId] ?? null;
        if ($before === null) {
            return [];
        }
        $after = LastPrice::split($before->fine, (new StockEvent($data))->toEntry());
        $old = [];
        foreach ($this->portfolio->typed($userId, $stockId, $data['split_on']) as $typed) {
            if (abs($typed->price * 1000 - $before->fine) >= abs($typed->price * 1000 - $after)) {
                break;
            }
            $old[] = $typed;
        }

        return $old;
    }

    /** Defter baştan sona geçerli mi: hiçbir gün eldekinden fazla lot ya da hak yazılmamış, hiçbir değer sınırı aşmamış olmalı. */
    private function check(int $userId, int $stockId, string $field): void
    {
        $entries = $this->portfolio->entries($userId, '9999-12-31', $stockId)[$stockId] ?? [];
        $locale = app()->getLocale();
        $date = fn (string $day) => CarbonImmutable::parse($day)->locale($locale)->translatedFormat('j F Y');
        $lots = fn (int $quantity) => AssetText::lots($quantity, $locale, Privacy::enabled());
        try {
            StockBook::validate(StockPortfolio::sorted([...$entries, ...$this->portfolio->typed($userId, $stockId)]));
        } catch (Oversold $e) {
            throw ValidationException::withMessages([$field => __('portfolio.error.oversold', [
                'date' => $date($e->trade->day), 'held' => $lots($e->held), 'sold' => $lots($e->trade->quantity),
            ])]);
        } catch (RightsRefused $e) {
            // Formda sorun günündeyse uyarı da gün alanında görünür.
            $wrongDay = $field === 'quantity' && in_array($e->reason, [RightsRefused::LATE, RightsRefused::NONE], true);
            throw ValidationException::withMessages([$wrongDay ? 'traded_on' : $field => __('stocks.error.rights.'.$e->reason, [
                'date' => $date($e->day), 'left' => $lots($e->left), 'asked' => $lots($e->asked),
            ])]);
        } catch (StockLimit) {
            throw ValidationException::withMessages([$field => __('stocks.error.limit', ['lots' => AssetText::decimal(StockBook::MAX_QUANTITY, $locale)])]);
        }
    }
}
