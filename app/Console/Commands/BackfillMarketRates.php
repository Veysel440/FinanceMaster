<?php

namespace App\Console\Commands;

use App\Services\Market\RateHistory;
use App\Services\Market\TcmbClient;
use App\Support\BusinessDate;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Eksik ay sonu kurlarını TCMB arşivinden tamamlar (ADR 0036). Saatte bir
 * çalışır; eksik yoksa hiç istek gitmez. Tatilde bülten çıkmaz: önceki iş
 * gününe bakılır.
 */
class BackfillMarketRates extends Command
{
    protected $signature = 'finance:backfill-rates';

    protected $description = 'Geçmiş ay sonlarının döviz kurlarını TCMB arşivinden tamamlar.';

    public function handle(TcmbClient $tcmb, RateHistory $history): int
    {
        if (! config('market.enabled')) {
            $this->info('Kur takibi kapalı (MARKET_RATES_ENABLED).');

            return self::SUCCESS;
        }

        $month = BusinessDate::today()->startOfMonth();
        $filled = 0;
        $stopAt = hrtime(true) + (int) config('market.history_seconds') * 1_000_000_000;
        for ($i = 0; $i < (int) config('market.history_months'); $i++) {
            $end = $month->subMonthsNoOverflow($i)->subDay();
            if ($history->covers($end)) {
                continue;
            }
            if ($filled > 0 && hrtime(true) >= $stopAt) {
                break;
            }
            try {
                for ($back = 0; $back <= RateHistory::MAX_GAP_DAYS; $back++) {
                    $quotes = $tcmb->archive($end->subDays($back));
                    if ($quotes !== null) {
                        $history->record($quotes);
                        $filled++;
                        break;
                    }
                }
            } catch (RuntimeException $e) {
                // Kaynak şu an yok: kalan aylar sonraki çalıştırmaya kalır.
                $this->warn($e->getMessage());

                return self::SUCCESS;
            }
        }
        $this->info("{$filled} ay sonu kuru tamamlandı.");

        return self::SUCCESS;
    }
}
