<?php

namespace App\Services\Import\Isolation;

use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Bir PHP betiğini ayrı süreçte, dar sınırlarla çalıştırır (ADR 0031).
 *
 * - Girdi yalnızca stdin'den gider; komut satırı sabittir, kabuk yoktur.
 *   Kullanıcı verisi hiçbir zaman komutun ya da argümanların parçası olmaz.
 * - Ortam boşaltılır: veritabanı parolası, APP_KEY ve diğer gizli değerler
 *   alt sürece geçmez; yalnızca PATH gibi çalışma için gerekenler kalır.
 * - Bellek (memory_limit), gerçek geçen süre (süre dolunca SIGKILL) ve
 *   çıktı boyutu (aşılınca SIGKILL) sınırlıdır.
 * - open_basedir yalnızca betiğin ihtiyaç duyduğu dizinleri açar (.env ve
 *   storage dışarıda kalır); ağ, süreç başlatma ve kabuk işlevleri kapalıdır.
 * - Alt süreç ne olursa olsun (bellek, yığın taşması, sinyal) çağıran süreç
 *   çalışmayı sürdürür; sonuç WorkerFailed olarak döner.
 */
final class IsolatedPhp
{
    /** Alt sürece geçen ortam değişkenleri: yalnızca çalışmak için gerekenler. */
    private const ENV_ALLOW = ['PATH', 'LANG', 'LC_ALL', 'TZ', 'TMPDIR', 'TEMP', 'TMP', 'SYSTEMROOT', 'WINDIR', 'PATHEXT'];

    private const DISABLED_FUNCTIONS = 'exec,passthru,shell_exec,system,proc_open,popen,pcntl_exec,pcntl_fork,putenv,mail,dl,symlink,link';

    /** Hata sınıflandırması için stderr'in son bu kadar baytı tutulur (günlüğe yazılmaz). */
    private const STDERR_KEEP = 2048;

    /**
     * stderr'e en fazla bu kadar bayt. Symfony Process stderr'i kendi içinde
     * biriktirir; sınırsız uyarı basan süreç çağıranın belleğini büyütmesin.
     */
    private const STDERR_MAX = 256 * 1024;

    public function __construct(private ?string $binary = null) {}

    /**
     * @param  list<string>  $allowedPaths  Betiğin okuyabileceği dizinler (open_basedir).
     * @param  list<string>  $arguments  Betiğe giden sabit argümanlar (yapılandırma; asla kullanıcı verisi).
     * @return string Alt sürecin stdout çıktısı (en fazla $maxOutputBytes).
     *
     * @throws WorkerFailed
     */
    public function run(string $script, string $input, string $memoryLimit, float $timeoutSeconds, int $maxOutputBytes, array $allowedPaths, array $arguments = []): string
    {
        $process = new Process([...$this->command($script, $memoryLimit, $timeoutSeconds, $allowedPaths), ...$arguments], dirname($script), $this->environment(), $input, $timeoutSeconds);

        $stdout = '';
        $stderr = '';
        $stderrBytes = 0;
        $started = hrtime(true);
        $elapsed = fn (): int => (int) ((hrtime(true) - $started) / 1_000_000);

        $tooLarge = false;
        try {
            $process->start();
            // Yineleyici çıktıyı geldikçe verir, kendi tamponunda tutmaz ve her
            // turda süre sınırını denetler (aşılırsa ProcessTimedOutException).
            foreach ($process as $type => $buffer) {
                if ($type === Process::OUT) {
                    $stdout .= $buffer;
                    $tooLarge = strlen($stdout) > $maxOutputBytes;
                } else {
                    $stderrBytes += strlen($buffer);
                    // Ölümcül hata iletisi sonda olur: son baytlar tutulur.
                    $stderr = substr($stderr.$buffer, -self::STDERR_KEEP);
                    $tooLarge = $stderrBytes > self::STDERR_MAX;
                }
                if ($tooLarge) {
                    break;
                }
            }
            if ($tooLarge) {
                $process->stop(0);

                throw new WorkerFailed(WorkerFailed::OUTPUT_TOO_LARGE, milliseconds: $elapsed());
            }
            $process->wait();
        } catch (ProcessTimedOutException) {
            $process->stop(0);

            throw new WorkerFailed(WorkerFailed::TIMEOUT, milliseconds: $elapsed());
        } catch (ProcessSignaledException $e) {
            // Dışarıdan gelen sinyal (çekirdeğin bellek katili, SIGKILL, SIGSEGV):
            // yalnızca Linux'ta görülür; Windows'ta süreç çıkış koduyla biter.
            throw new WorkerFailed($this->classify($stderr), 128 + $e->getSignal(), $e->getSignal(), $elapsed());
        }

        $exitCode = $process->getExitCode();
        if ($exitCode !== 0) {
            $signal = $process->hasBeenSignaled() ? $process->getTermSignal() : null;
            throw new WorkerFailed($this->classify($stderr), $exitCode, $signal, $elapsed());
        }

        return $stdout;
    }

    private function classify(string $stderr): string
    {
        return str_contains($stderr, 'Allowed memory size') ? WorkerFailed::MEMORY : WorkerFailed::CRASHED;
    }

    /**
     * @param  list<string>  $allowedPaths
     * @return list<string>
     */
    private function command(string $script, string $memoryLimit, float $timeoutSeconds, array $allowedPaths): array
    {
        $ini = [
            'memory_limit' => $memoryLimit,
            // Gerçek süre sınırını çağıran uygular; bu, CPU süresine ek bir sigorta.
            'max_execution_time' => (string) (int) ceil($timeoutSeconds),
            'display_errors' => 'stderr',
            'display_startup_errors' => '0',
            'log_errors' => '0',
            'html_errors' => '0',
            'error_log' => '',
            'zend.exception_ignore_args' => '1',
            'allow_url_fopen' => '0',
            'allow_url_include' => '0',
            'disable_functions' => self::DISABLED_FUNCTIONS,
            'auto_prepend_file' => '',
            'auto_append_file' => '',
        ];

        // Windows'ta -d değeri ANSI kod sayfasına çevrilir; ASCII dışı bir yol
        // (ör. "İ" içeren kullanıcı klasörü) bozulur ve open_basedir her şeyi
        // kapatır. Yalnızca o geliştirme ortamında atlanır; üretim Linux'tur.
        $basedir = implode(PATH_SEPARATOR, $allowedPaths);
        if (DIRECTORY_SEPARATOR !== '\\' || preg_match('/[^\x20-\x7E]/', $basedir) !== 1) {
            $ini['open_basedir'] = $basedir;
        }

        $command = [$this->binary()];
        foreach ($ini as $key => $value) {
            $command[] = '-d';
            $command[] = "{$key}={$value}";
        }
        $command[] = $script;

        return $command;
    }

    /**
     * Varsayılan ortamın her değişkeni kaldırılır (false), izinli olanlar
     * yeniden eklenir. Laravel .env değerlerini getenv(), $_ENV ve $_SERVER'a
     * yazar; üçü de taranır.
     *
     * @return array<string, string|false>
     */
    private function environment(): array
    {
        $env = [];
        foreach ([getenv(), $_ENV, $_SERVER] as $source) {
            foreach (array_keys($source) as $name) {
                if (is_string($name) && $name !== '') {
                    $env[$name] = false;
                }
            }
        }

        foreach (self::ENV_ALLOW as $allowed) {
            $value = getenv($allowed);
            if ($value === false) {
                continue;
            }
            // Windows'ta adlar büyük-küçük harf duyarsızdır (SystemRoot).
            foreach (array_keys($env) as $name) {
                if (strcasecmp($name, $allowed) === 0) {
                    unset($env[$name]);
                }
            }
            $env[$allowed] = $value;
        }

        return $env;
    }

    private function binary(): string
    {
        if ($this->binary !== null && $this->binary !== '') {
            return $this->binary;
        }

        // FrankenPHP içinde PHP_BINARY web sunucusudur; CLI ikilisi aranır.
        return $this->binary = (new PhpExecutableFinder)->find(false) ?: 'php';
    }
}
