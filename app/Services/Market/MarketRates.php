<?php

namespace App\Services\Market;

use App\Domain\Market\MarketSymbol;
use App\Domain\Market\Quote;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Son fiyatlar: sembol başına tek satır (ADR 0034). Sayfalar yalnızca buradan
 * okur; kaynağa yalnızca RateRefresher gider.
 */
final class MarketRates
{
    public function __construct(private RateHistory $history) {}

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
        $accepted = [];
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
            $accepted[] = $quote;
            $rows[] = [
                'symbol' => $quote->symbol->value, 'buy' => $quote->buy, 'sell' => $quote->sell,
                'change' => $quote->change, 'source' => $quote->source,
                'quoted_at' => $quote->quotedAt->utc(), 'fetched_at' => $now->utc(),
            ];
        }

        if ($rows !== []) {
            DB::table('market_rates')->upsert($rows, ['symbol'], ['buy', 'sell', 'change', 'source', 'quoted_at', 'fetched_at']);
            $this->history->record($accepted);
        }

        return ['stored' => count($rows), 'rejected' => $rejected];
    }

    /**
     * Ekrandaki sırayla son fiyatlar; hiç alınmamış sembol listede yoktur.
     * Kaynağı yenilenirken kendisi gelmeyen kalem (kaldırılmış ya da sürekli
     * hatalı) eski fiyatıyla güncelmiş gibi durmasın diye listeden düşer.
     *
     * @return list<StoredRate>
     */
    public function latest(): array
    {
        $rows = config('market.enabled') ? $this->rows() : [];
        $newest = [];
        foreach ($rows as $row) {
            $known = $newest[$row->source] ?? null;
            $newest[$row->source] = $known === null ? $row->fetchedAt : $known->max($row->fetchedAt);
        }
        $minutes = (int) config('market.alert_minutes');

        return $this->ordered(
            array_filter($rows, fn (StoredRate $r) => $r->fetchedAt->greaterThanOrEqualTo($newest[$r->source]->subMinutes($minutes))),
            MarketSymbol::cases(),
        );
    }

    /**
     * Şu an yenilenebilen fiyatlar. Kaynağa ulaşılıyorsa hafta sonu ve tatilde
     * piyasa saati eski olabilir; ulaşılamıyorsa fiyat bugünün sayılmaz (ADR 0048).
     *
     * @return array<string, StoredRate> Sembol → fiyat.
     */
    public function current(): array
    {
        return array_column(array_filter($this->latest(), fn (StoredRate $r) => ! $r->isStale()), null, 'symbol');
    }

    /** O gün ya da sonrasında kaynaktan alındı mı? Alındıysa aradaki boş günler tatildir. */
    public function reachedOn(string $symbol, string $day): bool
    {
        $at = DB::table('market_rates')->where('symbol', $symbol)->value('fetched_at');

        return $at !== null && BusinessDate::dateOf(CarbonImmutable::parse((string) $at, 'UTC'))->toDateString() >= $day;
    }

    /**
     * Giriş ve genel bakıştaki üç fiyat.
     *
     * @return list<StoredRate>
     */
    public function headline(): array
    {
        return config('market.enabled') ? $this->ordered($this->rows(MarketSymbol::HEADLINE), MarketSymbol::HEADLINE) : [];
    }

    /**
     * @param  array<string, StoredRate>  $rows
     * @param  list<MarketSymbol>  $symbols
     * @return list<StoredRate>
     */
    private function ordered(array $rows, array $symbols): array
    {
        $list = [];
        foreach ($symbols as $symbol) {
            if (isset($rows[$symbol->value])) {
                $list[] = $rows[$symbol->value];
            }
        }

        return $list;
    }

    /**
     * Verilen sembollerden biri bu kadar saniyedir alınamadı mı?
     *
     * @param  list<MarketSymbol>  $symbols
     */
    public function olderThan(int $seconds, array $symbols): bool
    {
        $rows = $this->rows($symbols);
        $limit = CarbonImmutable::now()->subSeconds($seconds);
        foreach ($symbols as $symbol) {
            $row = $rows[$symbol->value] ?? null;
            if ($row === null || $row->fetchedAt->lessThan($limit)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Aşırı sıçrama: bir gün içinde %20, sonrasında iki kat. İki kattan büyük
     * fark birim hatasıdır (kaynakta 1000 kat yanlış kur görüldü), süreyle
     * kabul edilmez; paradan sıfır atılırsa satır elle silinir.
     */
    private function jumps(Quote $quote, ?StoredRate $previous, CarbonImmutable $now): bool
    {
        if ($previous === null) {
            return false;
        }
        if ($previous->fetchedAt->lessThan($now->subDay())) {
            return $quote->sell > $previous->sell * 2 || $quote->sell * 2 < $previous->sell;
        }

        return abs($quote->sell - $previous->sell) * 100 > $previous->sell * (int) config('market.max_jump_percent');
    }

    /**
     * @param  list<MarketSymbol>|null  $symbols  Boşsa hepsi.
     * @return array<string, StoredRate>
     */
    private function rows(?array $symbols = null): array
    {
        $query = DB::table('market_rates');
        if ($symbols !== null) {
            $query->whereIn('symbol', array_column($symbols, 'value'));
        }
        $rows = [];
        foreach ($query->get() as $row) {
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
