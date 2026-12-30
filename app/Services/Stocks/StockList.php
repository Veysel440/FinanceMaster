<?php

namespace App\Services\Stocks;

use App\Models\Stock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Hisse listesinin yenilenmesi (ADR 0077). Ya bütün liste yazılır ya hiçbiri:
 * kaynak susarsa ya da eksik verirse eldeki liste kalır.
 */
final class StockList
{
    /** Elle eklenen hisse bu kadar günden eskiyse kodu listedekiyle eşlenmez: kod başka şirkete geçmiş olabilir. */
    private const MATCH_DAYS = 60;

    /** Liste herkese ortaktır: kullanıcı başına günde bu kadar kod eklenir. */
    private const DAILY_ADDS = 10;

    public function __construct(private OpenFigiClient $figi) {}

    /**
     * Listede olmayan hissenin kodunu ekler; adı, liste yenilenince gelir.
     *
     * @return 'done'|'exists'|'limit'
     */
    public function add(int $userId, string $code): string
    {
        if (Stock::where('live_code', $code)->exists()) {
            return 'exists';
        }
        if (! RateLimiter::attempt('stock-add:'.$userId, self::DAILY_ADDS, fn () => true, 86_400)) {
            return 'limit';
        }
        Stock::createOrFirst(['live_code' => $code], ['code' => $code]);

        return 'done';
    }

    public function syncedAt(): ?CarbonImmutable
    {
        $at = Stock::max('synced_at');

        return $at === null ? null : CarbonImmutable::parse($at);
    }

    public function olderThan(int $days): bool
    {
        return $this->syncedAt()?->lessThanOrEqualTo(now()->subDays($days)) ?? true;
    }

    /**
     * @param  bool  $shrink  Liste belirgin küçülmüş olsa da yaz.
     * @return array{ok: bool, message: string}
     */
    public function refresh(bool $shrink = false): array
    {
        try {
            $found = $this->figi->fetch();
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return DB::transaction(fn () => $this->store($found, $shrink), 3);
    }

    /**
     * @param  array<string, array{figi: string, code: string, name: string, kind: string}>  $found
     * @return array{ok: bool, message: string}
     */
    private function store(array $found, bool $shrink): array
    {
        $stocks = Stock::query()->lockForUpdate()->get();
        $known = $stocks->whereNotNull('figi')->keyBy('figi');
        $byHand = $stocks->whereNull('figi')->whereNotNull('live_code')
            ->where('created_at', '>=', now()->subDays(self::MATCH_DAYS))->keyBy('live_code');

        // Kod başına tek hisse; aynı kod iki kez gelirse bildiğimiz hisse kalır. Geçici
        // koda dönen hisse listeye girmez: eski koduyla kalır, etkin olmaktan çıkar.
        $items = [];
        foreach ($found as $figi => $item) {
            $other = $items[$item['code']] ?? null;
            if (preg_match(Stock::CODE, $item['code']) === 1
                && ($other === null || (! $known->has($other['figi']) && $known->has($figi)))) {
                $items[$item['code']] = $item;
            }
        }
        if ($items === [] || (! $shrink && ($lost = $this->shrunk($known, $items)) !== null)) {
            return ['ok' => false, 'message' => 'Hisse listesi yazılmadı: '.($items === [] ? 'kaynak boş döndü.' : $lost)];
        }

        $matched = [];
        $new = [];
        foreach ($items as $code => $item) {
            $stock = $known->get($item['figi']) ?? $byHand->get($code);
            $stock === null ? $new[] = $item : $matched[$stock->id] = $item;
        }

        // Önce yerinden olacak kodlar boşalır, sonra yenileri yazılır: iki hisse kod
        // değiştirdiğinde ya da kod başka şirkete geçtiğinde benzersiz dizine takılmaz.
        $freed = $stocks->whereNotNull('live_code')->filter(fn (Stock $stock) => isset($matched[$stock->id])
            ? $matched[$stock->id]['code'] !== $stock->live_code
            : $stock->figi !== null || isset($items[$stock->live_code]));
        Stock::whereKey($freed->modelKeys())->update(['live_code' => null]);

        foreach ($stocks as $stock) {
            if (isset($matched[$stock->id])) {
                $stock->update([...$matched[$stock->id], 'live_code' => $matched[$stock->id]['code']]);
            }
        }
        foreach (array_chunk($new, 200) as $chunk) {
            Stock::insert(array_map(fn (array $item) => [...$item, 'live_code' => $item['code'], 'created_at' => now()], $chunk));
        }
        Stock::whereIn('figi', array_column($items, 'figi'))->update(['synced_at' => now()]);

        return ['ok' => true, 'message' => count($items).' hisse; '.count($new).' yeni, '.$freed->count().' kod değişti ya da kalktı.'];
    }

    /**
     * Bir türde etkin hisselerin beşte birinden çoğu kaybolduysa kaynak eksiktir.
     * Küçük türde birkaç hissenin gerçekten çıkması listeyi durdurmasın diye taban vardır.
     *
     * @param  Collection<string, Stock>  $known
     * @param  array<string, array{figi: string, code: string, name: string, kind: string}>  $items
     */
    private function shrunk(Collection $known, array $items): ?string
    {
        $now = array_count_values(array_column($items, 'kind'));
        foreach ($known->whereNotNull('live_code')->countBy('kind') as $kind => $before) {
            $lost = $before - ($now[$kind] ?? 0);
            if ($lost > 5 && $lost * 5 > $before) {
                return "{$kind} türünde {$before} hisseden {$lost} tanesi kayıp (gerçekse --force ile yazılır).";
            }
        }

        return null;
    }
}
