<?php

/*
 * Test yardımcısı: verilen .xlsx dosyasını ayrı bir PHP sürecinde okur.
 * İkinci argüman verilirse, dosya belleğe alındıktan sonra bellek sınırı
 * o anki kullanımın o kadar MB üstüne çekilir; okuma ortasında yakalanamayan
 * bir bellek hatası böylece her ortamda aynı yerde oluşur. Testler, ölümcül
 * hatadan sonra geçici dizinde ham dosyanın kalmadığını denetler.
 *
 * Kullanım: php -d sys_temp_dir=<dizin> xlsx-read.php <xlsx-yolu> [ek-MB]
 */

use App\Services\Import\InvalidStatementFile;
use App\Services\Import\Xlsx\XlsxTableReader;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$bytes = (string) file_get_contents($argv[1]);
if (isset($argv[2])) {
    ini_set('memory_limit', (string) (memory_get_usage(true) + (int) $argv[2] * 1024 * 1024));
}

try {
    echo json_encode(['ok' => true, 'rows' => count((new XlsxTableReader)->table($bytes))]), PHP_EOL;
} catch (InvalidStatementFile $e) {
    echo json_encode(['ok' => false, 'code' => $e->getMessage()]), PHP_EOL;
}
