<?php

namespace App\Services\Market;

use App\Domain\Market\MarketSymbol;
use App\Domain\Market\Quote;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Son fiyatlar: sembol başına tek satır (ADR 0034). Sayfalar yalnızca buradan
 * okur; dış kaynağa kullanıcı isteğiyle hiç gidilmez.
 */
final class MarketRates
{
    /**
     * Geçerli fiyatları yazar. Hatalı görünen değer eskisinin üstüne yazılmaz;
     * eldekinden eski bir fiyat (ör. dünkü TCMB bülteni) yok sayılır.
     *
     * @param  list<Quote>  $quotes
     * @return array{stored: int, rejected: list<string>}
     */
    public function store(array $quotes): array
    {
        $now = CarbonImmutable::now();
        $current = $this->rows();
        $rows = [];
        $rejected = [];

        foreach ($quotes as $quote) {
            $previous = $current[$quote->symbol->value] ?? null;
            if ($previous !== null && $quote->quotedAt->lessThan($previous->quotedAt)) {
                continue;
            }
            if (! $quote->isSane($now) || $this->jumps($quote, $previous, $now)) {
                $rejected[] = $quote->symbol->value;

                continue;
            }
            $rows[] = [
                'symbol' => $quote->symbol->value, 'buy' => $quote->buy, 'sell' => $quote->sell,
                'change' => $quote->change, 'source' => $quote->source,
                'quoted_at' => $quote->quotedAt->utc(), 'fetched_at' => $now->utc(),
            ];
        }

        if ($rows !== []) {
            DB::table('market_rates')->upsert($rows, ['symbol'], ['buy', 'sell', 'change', 'source', 'quoted_at', 'fetched_at']);
        }

        return ['stored' => count($rows), 'rejected' => $rejected];
    }

    /**
     * Ekrandaki sırayla son fiyatlar; hiç alınmamış sembol listede yoktur.
     *
     * @return list<StoredRate>
     */
    public function latest(): array
    {
        if (! config('market.enabled')) {
            return [];
        }
        $rows = $this->rows();
        $list = [];
        foreach (MarketSymbol::cases() as $symbol) {
            if (isset($rows[$symbol->value])) {
                $list[] = $rows[$symbol->value];
            }
        }

        return $list;
    }

    /**
     * Verilen sembollerden biri bu kadar dakikadır alınamadı mı?
     *
     * @param  list<MarketSymbol>  $symbols
     */
    public function olderThan(int $minutes, array $symbols): bool
    {
        $rows = $this->rows();
        $limit = CarbonImmutable::now()->subMinutes($minutes);
        foreach ($symbols as $symbol) {
            $row = $rows[$symbol->value] ?? null;
            if ($row === null || $row->fetchedAt->lessThan($limit)) {
                return true;
            }
        }

        return false;
    }

    /** Bir gün içindeki aşırı sıçrama. Eldeki fiyat bir günden eskiyse yeni fiyat kabul edilir. */
    private function jumps(Quote $quote, ?StoredRate $previous, CarbonImmutable $now): bool
    {
        if ($previous === null || $previous->fetchedAt->lessThan($now->subDay())) {
            return false;
        }

        return abs($quote->sell - $previous->sell) * 100 > $previous->sell * (int) config('market.max_jump_percent');
    }

    /** @return array<string, StoredRate> */
    private function rows(): array
    {
        $rows = [];
        foreach (DB::table('market_rates')->get() as $row) {
            $rows[(string) $row->symbol] = new StoredRate(
                (string) $row->symbol,
                (int) $row->buy,
                (int) $row->sell,
                $row->change === null ? null : (int) $row->change,
                (string) $row->source,
                CarbonImmutable::parse((string) $row->quoted_at, 'UTC'),
                CarbonImmutable::parse((string) $row->fetched_at, 'UTC'),
            );
        }

        return $rows;
    }
}
