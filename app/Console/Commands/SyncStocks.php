<?php

namespace App\Console\Commands;

use App\Services\Stocks\StockList;
use Illuminate\Console\Command;

/**
 * BIST hisselerinin listesini yeniler (ADR 0077). Saatte bir bakar, listeyi haftada
 * bir alır: başarısız alım böylece bir hafta beklemez. Yaklaşık iki dakika sürer.
 */
class SyncStocks extends Command
{
    private const REFRESH_DAYS = 7;

    private const ALERT_DAYS = 21;

    protected $signature = 'finance:sync-stocks {--force : Haftası dolmadan ve liste küçülmüş olsa da yenile}';

    protected $description = 'BIST hisselerinin kod ve ad listesini yeniler.';

    public function handle(StockList $list): int
    {
        if (! config('stocks.enabled')) {
            $this->info('Hisseler kapalı (STOCKS_ENABLED).');

            return self::SUCCESS;
        }
        $force = (bool) $this->option('force');
        if (! $force && ! $list->olderThan(self::REFRESH_DAYS)) {
            $this->info('Hisse listesi güncel.');

            return self::SUCCESS;
        }

        $result = $list->refresh($force);
        $result['ok'] ? $this->info($result['message']) : $this->warn($result['message']);

        if ($list->olderThan(self::ALERT_DAYS)) {
            $this->error('Hisse listesi uzun süredir yenilenemiyor.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
