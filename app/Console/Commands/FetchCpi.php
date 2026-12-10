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
        $same = count($result['rows']) - $count;
        $this->info("{$count} TÜFE oranı güncellendi"
            .($result['skipped'] > 0 ? ", {$result['skipped']} geçersiz değer atlandı" : '')
            .($same > 0 ? ", {$same} oran değişmedi" : '').'.');

        // Hiç oran ya da bir grubun oranı gelmediyse seri kodu değişmiş
        // olabilir: gelen yazılır ama görev hata ile biter, işletim uyarısı
        // gider. Aksi hâlde veri sessizce eskir.
        $missing = array_values(array_diff(
            array_keys((array) config('inflation.evds.series', [])),
            array_unique(array_column($result['rows'], 'group')),
        ));
        if ($missing !== []) {
            $this->error('EVDS şu gruplar için oran döndürmedi: '.implode(', ', $missing).'. Seri kodlarını denetleyin (config/inflation.php).');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
