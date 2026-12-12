<?php

/*
 * Yalıtılmış bir alt süreci çalıştıran ve sonucu bekleyen "çağıran" süreç.
 * Test bu süreci SIGKILL ile öldürür ve sahipsiz kalan alt sürecin çekirdek
 * sınırlarıyla (worker-guard.php) kendiliğinden bittiğini doğrular.
 *
 * Kullanım: php isolation-caller.php <geçici-dizin> <betik> <çıktı-sınırı> <süre-sn>
 */

use App\Services\Import\Isolation\ImportTempFiles;
use App\Services\Import\Isolation\IsolatedPhp;
use App\Services\Import\Isolation\WorkerFailed;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

echo "started\n";
try {
    (new IsolatedPhp(null, new ImportTempFiles($argv[1])))
        ->run($argv[2], '', '64M', (float) $argv[4], (int) $argv[3], [dirname($argv[2]), $root.'/vendor', $root.'/app']);
} catch (WorkerFailed $e) {
    echo $e->reason, "\n";
}
