<?php

/*
 * Test yardımcısı: verilen PDF'i ayrı bir PHP sürecinde ayıklar ve sonucu
 * tek satır JSON olarak yazar. Bellek ya da yığın taşması gibi yakalanamayan
 * ölümcül hatalar test sürecini değil yalnızca bu süreci düşürür; test de
 * çıkış kodundan bunu görür (GHSA-2fjp-6r8q-fg35 regresyonu).
 *
 * Kullanım: php pdf-extract.php <pdf-yolu>
 */

use App\Services\Import\InvalidStatementFile;
use App\Services\Import\Pdf\PdfGuard;
use App\Services\Import\Pdf\PdfStatementExtractor;
use App\Services\Import\StatementParser;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$bytes = (string) file_get_contents($argv[1]);
$started = hrtime(true);

try {
    $result = (new PdfStatementExtractor(new PdfGuard, new StatementParser))->extract($bytes);
    $outcome = ['ok' => true, 'rows' => count($result['table'])];
} catch (InvalidStatementFile $e) {
    $outcome = ['ok' => false, 'code' => $e->getMessage()];
}

echo json_encode($outcome + [
    'seconds' => round((hrtime(true) - $started) / 1e9, 3),
    'peak_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
]), PHP_EOL;
