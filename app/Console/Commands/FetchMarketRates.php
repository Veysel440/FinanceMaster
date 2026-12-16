<?php

namespace App\Console\Commands;

use App\Domain\Market\MarketSymbol;
use App\Domain\Market\Quote;
use App\Services\Market\MarketRates;
use App\Services\Market\TcmbClient;
use App\Services\Market\TruncgilClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Altın, dolar ve euronun son fiyatını alır (ADR 0034). Dakikada bir çalışır;
 * kaynağın kısa kesintisi hata sayılmaz, uzun süren kesinti görevi hata ile
 * bitirir ve işletim uyarısı gider.
 */
class FetchMarketRates extends Command
{
    protected $signature = 'finance:fetch-rates';

    protected $description = 'Altın, dolar ve euronun son fiyatını alır.';

    public function handle(TruncgilClient $truncgil, TcmbClient $tcmb, MarketRates $rates): int
    {
        if (! config('market.enabled')) {
            $this->info('Kur takibi kapalı (MARKET_RATES_ENABLED).');

            return self::SUCCESS;
        }

        $this->refresh('Trunçgil', $truncgil->fetch(...), $rates);

        // Yedek: günde bir değişen kur, kesinti boyunca her dakika istenmez.
        $minutes = (int) config('market.fallback_minutes');
        if ($rates->olderThan($minutes, [MarketSymbol::Usd, MarketSymbol::Eur]) && Cache::add('market:tcmb-tried', true, $minutes * 60)) {
            $this->refresh('TCMB', $tcmb->fetch(...), $rates);
        }

        if ($rates->olderThan((int) config('market.alert_minutes'), MarketSymbol::cases())) {
            $this->error('Fiyatlar uzun süredir alınamıyor.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @param  callable(): list<Quote>  $fetch */
    private function refresh(string $name, callable $fetch, MarketRates $rates): void
    {
        try {
            $quotes = $fetch();
        } catch (RuntimeException $e) {
            $this->warn($e->getMessage());

            return;
        }

        $result = $rates->store($quotes);
        if ($result['rejected'] !== []) {
            Log::warning('MARKET_RATE_REJECTED', ['source' => $name, 'symbols' => $result['rejected']]);
        }
        $this->info("{$name}: {$result['stored']} fiyat alındı"
            .($result['rejected'] !== [] ? ', reddedilen: '.implode(', ', $result['rejected']) : '').'.');
    }
}
