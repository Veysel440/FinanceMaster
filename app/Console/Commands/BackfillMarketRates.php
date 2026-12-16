<?php

namespace App\Console\Commands;

use App\Domain\Market\Quote;
use App\Services\Market\RateHistory;
use App\Services\Market\TcmbClient;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use RuntimeException;
use UnexpectedValueException;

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
        $asked = false;
        $stopAt = hrtime(true) + (int) config('market.history_seconds') * 1_000_000_000;
        for ($i = 0; $i < (int) config('market.history_months'); $i++) {
            $end = $month->subMonthsNoOverflow($i)->subDay();
            if ($history->covers($end)) {
                continue;
            }
            try {
                for ($back = 0; $back <= RateHistory::MAX_GAP_DAYS; $back++) {
                    // Süre her istekten önce denetlenir: arşiv hep "yok" dese de tur uzamaz.
                    if ($asked && hrtime(true) >= $stopAt) {
                        break 2;
                    }
                    $asked = true;
                    $quotes = $this->bulletin($tcmb, $end->subDays($back));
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

    /**
     * Okunamayan bülten tatil gibi geçilir: tek bozuk gün, daha eski ayları durdurmaz.
     *
     * @return list<Quote>|null
     */
    private function bulletin(TcmbClient $tcmb, CarbonImmutable $day): ?array
    {
        try {
            return $tcmb->archive($day);
        } catch (UnexpectedValueException $e) {
            $this->warn($day->toDateString().': '.$e->getMessage());

            return null;
        }
    }
}
