<?php

namespace App\Console\Commands;

use App\Domain\Market\MarketSymbol;
use App\Services\Market\MarketRates;
use App\Services\Market\RateRefresher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * Altın ve döviz fiyatlarını alır (ADR 0034). Dakikada bir çalışır;
 * kaynağın kısa kesintisi hata sayılmaz, uzun süren kesinti görevi hata ile
 * bitirir ve işletim uyarısı gider.
 */
class FetchMarketRates extends Command
{
    protected $signature = 'finance:fetch-rates {--wait=0 : Başlamadan önce beklenecek saniye (en çok 30)}';

    protected $description = 'Altın ve döviz fiyatlarını alır.';

    public function handle(RateRefresher $refresher, MarketRates $rates): int
    {
        if (! config('market.enabled')) {
            $this->info('Kur takibi kapalı (MARKET_RATES_ENABLED).');

            return self::SUCCESS;
        }

        $wait = min(30, max(0, (int) $this->option('wait')));
        if ($wait > 0) {
            Sleep::for($wait)->seconds();
        }
        $this->report($refresher->main());

        // Yedek: günde bir değişen kur, kesinti boyunca her dakika istenmez.
        $minutes = (int) config('market.fallback_minutes');
        if ($rates->olderThan($minutes * 60, [MarketSymbol::Usd, MarketSymbol::Eur]) && Cache::add('market:tcmb-tried', true, $minutes * 60)) {
            $this->report($refresher->fallback());
        }

        if ($rates->olderThan((int) config('market.alert_minutes') * 60, MarketSymbol::HEADLINE)) {
            $this->error('Fiyatlar uzun süredir alınamıyor.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @param  array{ok: bool, message: string}  $result */
    private function report(array $result): void
    {
        $result['ok'] ? $this->info($result['message']) : $this->warn($result['message']);
    }
}
