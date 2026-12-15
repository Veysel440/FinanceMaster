<?php

namespace App\Services\Backup;

use App\Services\Backup\Exceptions\BackupException;
use App\Support\ProcessSupport;
use Closure;
use Throwable;

/**
 * Bir dış komutu kabuk kullanmadan çalıştırır ve çıktısını ya da girdisini
 * parça parça aktarır (mysqldump, mysql, tar). Veri belleğe toplanmaz.
 * Hata çıktısı geçici bir dosyaya yazılır; böylece süreç stderr'e çok
 * yazdığında boru dolup kilitlenmez.
 */
class StreamingProcess
{
    /**
     * @param  list<string>  $command  Komut ve argümanları (kabuk yorumlanmaz).
     * @param  (Closure(string): void)|null  $onOutput  stdout parçaları.
     * @param  iterable<string>|null  $input  stdin'e yazılacak parçalar.
     */
    public static function run(array $command, ?Closure $onOutput = null, ?iterable $input = null): void
    {
        if ($onOutput !== null && $input !== null) {
            throw new BackupException('Aynı anda hem girdi hem çıktı akışı desteklenmez.');
        }

        if (! (new ProcessSupport)->available()) {
            throw new BackupException('Bu sunucuda komut çalıştırılamıyor (proc_open kapalı). Yedeği barındırma panelinden alın.');
        }

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $stderrFile = tempnam(sys_get_temp_dir(), 'fmerr');
        if ($stderrFile === false) {
            throw new BackupException('Geçici dosya oluşturulamadı.');
        }

        $descriptors = [
            0 => $input !== null ? ['pipe', 'r'] : ['file', $null, 'r'],
            1 => $onOutput !== null ? ['pipe', 'w'] : ['file', $null, 'w'],
            2 => ['file', $stderrFile, 'w'],
        ];

        $process = @proc_open($command, $descriptors, $pipes);
        if (! is_resource($process)) {
            @unlink($stderrFile);
            throw new BackupException("Komut başlatılamadı: {$command[0]}");
        }

        $brokenPipe = false;
        try {
            if ($onOutput !== null) {
                while (! feof($pipes[1])) {
                    $chunk = fread($pipes[1], 65536);
                    if ($chunk === false) {
                        break;
                    }
                    if ($chunk !== '') {
                        $onOutput($chunk);
                    }
                }
                fclose($pipes[1]);
            }

            if ($input !== null) {
                foreach ($input as $chunk) {
                    if (! self::writeAll($pipes[0], $chunk)) {
                        // Süreç girdiyi okumayı bıraktı (çoğunlukla hata verip çıktı);
                        // asıl neden aşağıda çıkış kodu ve hata çıktısıyla bildirilir.
                        $brokenPipe = true;
                        break;
                    }
                }
                fclose($pipes[0]);
            }
        } catch (Throwable $e) {
            // Aktarım bizim tarafımızda kesildi: yarım iş bırakan süreci durdur.
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_terminate($process);
            proc_close($process);
            @unlink($stderrFile);
            throw $e;
        }

        $exitCode = proc_close($process);
        $stderr = trim((string) @file_get_contents($stderrFile, length: 4000));
        @unlink($stderrFile);

        if ($exitCode !== 0 || $brokenPipe) {
            $name = basename($command[0]);
            throw new BackupException("{$name} başarısız oldu (çıkış kodu {$exitCode})".($stderr !== '' ? ": {$stderr}" : '.'));
        }
    }

    /**
     * @param  resource  $pipe
     */
    private static function writeAll($pipe, string $data): bool
    {
        $length = strlen($data);
        $written = 0;
        while ($written < $length) {
            $n = @fwrite($pipe, substr($data, $written));
            if ($n === false || $n === 0) {
                return false;
            }
            $written += $n;
        }

        return true;
    }
}
