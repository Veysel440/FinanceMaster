<?php

namespace App\Console\Commands;

use App\Services\Inflation\CpiRates;
use App\Services\Inflation\EvdsClient;
use App\Support\BusinessDate;
use Illuminate\Console\Command;
use Throwable;

/**
 * TCMB EVDS'den son ayların TÜFE verisini çeker (ADR 0028). Anahtar tanımlı
 * değilse hiçbir şey yapmaz: veri CSV ile de yüklenebilir.
 */
class FetchCpi extends Command
{
    protected $signature = 'finance:fetch-cpi';

    protected $description = 'Resmî TÜFE verisini TCMB EVDS\'den çeker.';

    public function handle(EvdsClient $evds, CpiRates $cpi): int
    {
        if (blank(config('inflation.evds.key'))) {
            $this->info('EVDS_API_KEY tanımlı değil; TÜFE çekilmedi.');

            return self::SUCCESS;
        }

        try {
            $result = $evds->fetch(BusinessDate::today());
        } catch (Throwable $e) {
            // İstisna metni anahtarı içermez (yalnızca başlıkta gider); yine de
            // yalnızca sınıf ve bizim mesajımız yazılır.
            $this->error('TÜFE çekilemedi: '.class_basename($e).' '.$e->getMessage());

            return self::FAILURE;
        }

        $count = $cpi->store($result['rows'], 'evds');
        $this->info("{$count} TÜFE oranı güncellendi".($result['skipped'] > 0 ? ", {$result['skipped']} geçersiz değer atlandı" : '').'.');

        return self::SUCCESS;
    }
}
