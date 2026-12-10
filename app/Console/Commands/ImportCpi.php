<?php

namespace App\Console\Commands;

use App\Services\Inflation\CpiRates;
use Illuminate\Console\Command;

/**
 * Resmî TÜFE aylık değişimlerini CSV'den yükler (ADR 0028).
 *
 *   period,group,monthly_change
 *   2026-10,general,2.55
 *   2026-10,food,1,87
 *
 * Ayraç virgül ya da noktalı virgül olabilir; ondalık ayracı nokta ya da
 * virgüldür (Türkçe Excel çıktısı). Tek bir satır bile geçersizse hiçbir şey
 * yazılmaz ve hatalı satırlar listelenir.
 */
class ImportCpi extends Command
{
    protected $signature = 'finance:import-cpi {path : CSV dosyası}';

    protected $description = 'Resmî TÜFE aylık değişim oranlarını CSV dosyasından yükler.';

    private const MAX_ROWS = 20000;

    private const MAX_BYTES = 2 * 1024 * 1024;

    public function handle(CpiRates $cpi): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('Dosya okunamadı.');

            return self::FAILURE;
        }
        if (filesize($path) > self::MAX_BYTES) {
            $this->error('Dosya 2 MB sınırını aşıyor.');

            return self::FAILURE;
        }

        $lines = preg_split('/\r\n|\r|\n/', (string) file_get_contents($path)) ?: [];
        $lines[0] = preg_replace('/^\xEF\xBB\xBF/', '', $lines[0] ?? '');
        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), str_getcsv((string) $lines[0], $delimiter, '"', ''));
        if ($header !== ['period', 'group', 'monthly_change']) {
            $this->error('Başlık satırı "period,group,monthly_change" olmalı.');

            return self::FAILURE;
        }

        $rows = [];
        $errors = [];
        foreach (array_slice($lines, 1) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            if (count($rows) + count($errors) >= self::MAX_ROWS) {
                $errors[] = 'en çok '.self::MAX_ROWS.' satır yüklenebilir';

                break;
            }
            $cells = str_getcsv($line, $delimiter, '"', '');
            // Noktalı virgül ayracında ondalık virgül tek hücrede kalır; virgül
            // ayracında "1,87" iki hücreye bölünür: birleştirilir.
            if ($delimiter === ',' && count($cells) === 4 && ctype_digit(trim((string) $cells[3]))) {
                $cells = [$cells[0], $cells[1], trim((string) $cells[2]).'.'.trim((string) $cells[3])];
            }
            if (count($cells) !== 3) {
                $errors[] = 'satır '.($i + 2).': üç sütun olmalı';

                continue;
            }
            [$period, $group, $change] = array_map(fn ($c) => trim((string) $c), $cells);
            $problem = CpiRates::invalid($group, $period, $change);
            if ($problem !== null) {
                $errors[] = 'satır '.($i + 2).": {$problem}";

                continue;
            }
            if (isset($rows[$group.'|'.$period])) {
                $errors[] = 'satır '.($i + 2).": {$period} {$group} dosyada birden çok kez var";

                continue;
            }
            $rows[$group.'|'.$period] = ['group' => $group, 'period' => $period, 'monthly_change' => $change];
        }

        if ($errors !== []) {
            $this->error(count($errors).' hatalı satır; hiçbir şey yazılmadı.');
            foreach (array_slice($errors, 0, 20) as $e) {
                $this->line('  '.$e);
            }

            return self::FAILURE;
        }

        $count = $cpi->store(array_values($rows), 'csv');
        $same = count($rows) - $count;
        $this->info("{$count} TÜFE oranı yüklendi".($same > 0 ? ", {$same} oran zaten aynıydı" : '').'.');

        return self::SUCCESS;
    }
}
