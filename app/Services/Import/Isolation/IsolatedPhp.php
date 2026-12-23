<?php

namespace App\Services\Import\Isolation;

use App\Support\ProcessSupport;
use RuntimeException;
use Symfony\Component\Process\PhpExecutableFinder;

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
 *
 * stdin, stdout ve stderr boru değil, 0600 izinli geçici dosyalardır.
 * Borudan okuyan bir döngü (Symfony Process dahil) hızlı yazan bir süreçte
 * tek çağrıda sınırsız veri biriktirebilir; çağıranın belleği büyür. Burada
 * çağıran dosya boyutunu izler, sınır aşılınca süreci öldürür ve dosyadan en
 * fazla sınır kadar okur: belleği yapı gereği sınırlıdır. Aynı yol Windows'ta
 * da çalışır (orada borular engellemesiz okunamaz).
 */
final class IsolatedPhp
{
    /** Alt sürece geçen ortam değişkenleri: yalnızca çalışmak için gerekenler. */
    private const ENV_ALLOW = ['PATH', 'LANG', 'LC_ALL', 'TZ', 'TMPDIR', 'TEMP', 'TMP', 'SYSTEMROOT', 'WINDIR', 'PATHEXT'];

    private const DISABLED_FUNCTIONS = 'exec,passthru,shell_exec,system,proc_open,popen,pcntl_exec,pcntl_fork,putenv,mail,dl,symlink,link,stream_wrapper_restore';

    /** Her alt süreçte betikten önce çalışan sınırlar (bkz. dosyanın açıklaması). */
    private const GUARD = __DIR__.'/../../../../bin/worker-guard.php';

    /** Hata sınıflandırması için stderr'in son bu kadar baytı okunur (günlüğe yazılmaz). */
    private const STDERR_KEEP = 2048;

    /** stderr'e en fazla bu kadar bayt (ör. sonsuz uyarı basan ayrıştırıcı). */
    private const STDERR_MAX = 256 * 1024;

    /**
     * Boyut ve süre denetiminin aralığı (mikrosaniye). Sınır aşımında diske
     * en fazla bu sürede yazılabilecek kadar fazlası düşer; bellek etkilenmez.
     */
    private const POLL_MICROSECONDS = 2000;

    private const SIGKILL = 9;

    private ImportTempFiles $files;

    public function __construct(private ?string $binary = null, ?ImportTempFiles $files = null, private ProcessSupport $processes = new ProcessSupport)
    {
        $this->files = $files ?? ImportTempFiles::default();
    }

    /**
     * @param  list<string>  $allowedPaths  Betiğin okuyabileceği dizinler (open_basedir).
     * @param  list<string>  $arguments  Betiğe giden sabit argümanlar (yapılandırma; asla kullanıcı verisi).
     * @return string Alt sürecin stdout çıktısı (en fazla $maxOutputBytes).
     *
     * @throws WorkerFailed
     */
    public function run(string $script, string $input, string $memoryLimit, float $timeoutSeconds, int $maxOutputBytes, array $allowedPaths, array $arguments = []): string
    {
        // Alt süreç yoksa ana süreçte ayrıştırmaya geçilmez: yalıtım kalkardı.
        if (! $this->processes->available()) {
            throw new WorkerFailed(WorkerFailed::UNAVAILABLE);
        }

        $opened = [];
        try {
            [$in, $out, $err] = $opened = [$this->files->create(), $this->files->create(), $this->files->create()];
            if (fwrite($in[1], $input) !== strlen($input)) {
                throw new RuntimeException('Girdi yazılamadı.');
            }
            fflush($in[1]);
            if (DIRECTORY_SEPARATOR === '/') {
                // Kullanımda: temizlik görevi silmez. (Linux'ta kilit tavsiye
                // niteliğindedir, alt sürecin yazmasını engellemez; Windows'ta
                // zorunlu olduğu için orada tutulmaz. Süre sınırı zaten
                // dosyanın yaş eşiğine yaklaşmasını önler.)
                foreach ($opened as [, $handle]) {
                    $this->files->hold($handle);
                }
            }

            return $this->execute(
                [...$this->command($script, $memoryLimit, $timeoutSeconds, $maxOutputBytes, $allowedPaths), ...$arguments],
                dirname($script), [$in[0], $out, $err], $timeoutSeconds, $maxOutputBytes,
            );
        } finally {
            foreach ($opened as [$path, $handle]) {
                $this->files->remove($path, $handle);
            }
        }
    }

    /**
     * @param  list<string>  $command
     * @param  array{0: string, 1: array{0: string, 1: resource}, 2: array{0: string, 1: resource}}  $io
     *
     * @throws WorkerFailed
     */
    private function execute(array $command, string $cwd, array $io, float $timeoutSeconds, int $maxOutputBytes): string
    {
        [$inPath, [$outPath, $out], [$errPath, $err]] = $io;
        $started = hrtime(true);
        $elapsed = fn (): int => (int) ((hrtime(true) - $started) / 1_000_000);

        $descriptors = [0 => ['file', $inPath, 'r'], 1 => ['file', $outPath, 'w'], 2 => ['file', $errPath, 'w']] + $this->inheritedDescriptors();
        $pipes = [];
        // Dizi biçimindeki komut kabuksuz çalışır. İkili bulunamazsa uyarı
        // istisnaya çevrilmesin; sonuç yine WorkerFailed olur.
        set_error_handler(static fn (): bool => true);
        try {
            $process = proc_open($command, $descriptors, $pipes, $cwd, $this->environment());
        } finally {
            restore_error_handler();
        }
        if (! is_resource($process)) {
            throw new WorkerFailed(WorkerFailed::CRASHED, milliseconds: $elapsed());
        }

        $failure = null;
        while (true) {
            $status = proc_get_status($process);
            if (! $status['running']) {
                break;
            }
            if ($this->size($out) > $maxOutputBytes || $this->size($err) > self::STDERR_MAX) {
                $failure = WorkerFailed::OUTPUT_TOO_LARGE;
            } elseif ($elapsed() > $timeoutSeconds * 1000) {
                $failure = WorkerFailed::TIMEOUT;
            }
            if ($failure !== null) {
                $status = $this->kill($process);
                break;
            }
            usleep(self::POLL_MICROSECONDS);
        }
        proc_close($process);

        if ($failure === null && ($this->size($out) > $maxOutputBytes || $this->size($err) > self::STDERR_MAX)) {
            // Süreç son denetimden sonra sınırı aşıp çıkmış olabilir.
            $failure = WorkerFailed::OUTPUT_TOO_LARGE;
        }
        if ($failure !== null) {
            throw new WorkerFailed($failure, milliseconds: $elapsed());
        }

        if ($status['signaled']) {
            // Dışarıdan gelen sinyal (çekirdeğin bellek katili, SIGKILL, SIGSEGV):
            // yalnızca Linux'ta görülür; Windows'ta süreç çıkış koduyla biter.
            throw new WorkerFailed($this->classify($this->tail($err)), 128 + $status['termsig'], $status['termsig'], $elapsed());
        }
        if ($status['exitcode'] !== 0) {
            throw new WorkerFailed($this->classify($this->tail($err)), $status['exitcode'], null, $elapsed());
        }

        rewind($out);

        return (string) stream_get_contents($out, $maxOutputBytes);
    }

    /**
     * Süreci öldürür ve çıkmasını bekler.
     *
     * @param  resource  $process
     * @return array{running: bool, signaled: bool, termsig: int, exitcode: int}
     */
    private function kill($process): array
    {
        proc_terminate($process, self::SIGKILL);
        do {
            usleep(self::POLL_MICROSECONDS);
            $status = proc_get_status($process);
        } while ($status['running']);

        return $status;
    }

    /** @param resource $handle */
    private function size($handle): int
    {
        $stat = fstat($handle);

        return $stat === false ? 0 : $stat['size'];
    }

    /** @param resource $handle Ölümcül hata iletisi sonda olur: son baytlar okunur. */
    private function tail($handle): string
    {
        $size = $this->size($handle);
        fseek($handle, max(0, $size - self::STDERR_KEEP));

        return (string) stream_get_contents($handle, self::STDERR_KEEP);
    }

    private function classify(string $stderr): string
    {
        return str_contains($stderr, 'Allowed memory size') ? WorkerFailed::MEMORY : WorkerFailed::CRASHED;
    }

    /**
     * @param  list<string>  $allowedPaths
     * @return list<string>
     */
    private function command(string $script, string $memoryLimit, float $timeoutSeconds, int $maxOutputBytes, array $allowedPaths): array
    {
        $seconds = (int) ceil($timeoutSeconds);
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
            // worker-guard.php'nin okuduğu, çağıran ölse de geçerli sınırlar.
            // Dosya sınırı çıktı sınırının bir fazlası: aşım yine görülür.
            'financemaster.max_file_bytes' => (string) (max($maxOutputBytes, self::STDERR_MAX) + 1),
            'financemaster.cpu_seconds' => (string) ($seconds + 1),
            'financemaster.wall_seconds' => (string) ($seconds + 2),
        ];

        // Windows'ta -d değeri ANSI kod sayfasına çevrilir; ASCII dışı bir yol
        // (ör. "İ" içeren kullanıcı klasörü) bozulur ve open_basedir her şeyi
        // kapatır. Yalnızca o geliştirme ortamında atlanır; üretim Linux'tur.
        $guard = (string) realpath(self::GUARD);
        $basedir = implode(PATH_SEPARATOR, [...$allowedPaths, dirname($guard)]);
        if (DIRECTORY_SEPARATOR !== '\\' || preg_match('/[^\x20-\x7E]/', $basedir) !== 1) {
            // Tırnaksız "C:\a;D:\b" değerinde ";" INI yorumu sayılır, yalnız ilk dizin kalırdı.
            $ini['open_basedir'] = '"'.$basedir.'"';
            $ini['auto_prepend_file'] = $guard;
            // Uygulanamayan open_basedir'de alt süreç hiçbir şey yapmadan çıkar.
            $ini['financemaster.require_basedir'] = '1';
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
     * Çağıranın açık dosya tanıtıcıları (veritabanı soketi, kota kilidi,
     * başka isteklerin dosyaları) alt sürece geçmesin: PHP bunları kapatarak
     * açmaz (FD_CLOEXEC yok). Linux'ta açık her tanıtıcı numarası alt süreçte
     * /dev/null'a bağlanır. Tarama ile süreç başlatma arasında başka bir iş
     * parçacığının açtığı tanıtıcı kaçabilir; worker-guard.php php://fd'yi
     * kapattığı için alt süreç onu da açamaz.
     *
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function inheritedDescriptors(): array
    {
        $listing = DIRECTORY_SEPARATOR === '/' ? @scandir('/proc/self/fd') : false;
        if ($listing === false) {
            return [];
        }

        $descriptors = [];
        foreach ($listing as $entry) {
            if (ctype_digit($entry) && (int) $entry > 2) {
                $descriptors[(int) $entry] = ['file', '/dev/null', 'r'];
            }
        }

        return $descriptors;
    }

    /**
     * Alt sürecin ortamı yalnızca izinli değişkenlerdir; proc_open verilen
     * diziyi olduğu gibi kullanır, çağıranın ortamı (Laravel'in .env'den
     * yazdığı değerler dahil) devralınmaz.
     *
     * @return array<string, string>
     */
    private function environment(): array
    {
        $env = [];
        foreach (self::ENV_ALLOW as $name) {
            $value = getenv($name);
            if (is_string($value)) {
                $env[$name] = $value;
            }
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
