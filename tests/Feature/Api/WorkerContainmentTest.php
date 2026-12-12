<?php

namespace Tests\Feature\Api;

use App\Services\Import\Isolation\ImportTempFiles;
use App\Services\Import\Isolation\IsolatedPhp;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Paket 1.1 kapanış denetimi (ADR 0031): alt süreç çağıranın açık dosya
 * tanıtıcılarına ulaşamaz; çağıran ölse bile çıktı, CPU ve gerçek süre
 * sınırları çekirdek tarafından uygulanır.
 *
 * Tanıtıcı ve sinyal davranışı Linux'a özgüdür (üretim ve CI Linux'tur).
 * Windows'ta bu testler atlanmaz, açıkça "tamamlanmadı" işaretlenir.
 */
class WorkerContainmentTest extends TestCase
{
    private string $temp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temp = storage_path('framework/testing/containment-'.bin2hex(random_bytes(4)));
    }

    protected function tearDown(): void
    {
        foreach ((array) glob($this->temp.DIRECTORY_SEPARATOR.'*') as $file) {
            @unlink((string) $file);
        }
        @rmdir($this->temp);
        parent::tearDown();
    }

    private function requireLinux(): void
    {
        if (DIRECTORY_SEPARATOR !== '/' || ! is_dir('/proc/self/fd')) {
            $this->markTestIncomplete('Tanıtıcı ve sinyal davranışı yalnızca Linux\'ta denetlenebilir; Linux CI çalıştırır.');
        }
    }

    public function test_worker_cannot_reach_the_callers_open_descriptors(): void
    {
        $this->requireLinux();
        // Çağıranda açık bir "gizli" dosya ve bir soket (veritabanı bağlantısının yerine).
        $secret = $this->temp.'-gizli.txt';
        file_put_contents($secret, 'GIZLI');
        $handle = fopen($secret, 'r');
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $caller = $this->openDescriptors();

        try {
            $output = (new IsolatedPhp(null, new ImportTempFiles($this->temp)))->run(
                base_path('tests/Support/workers/fds.php'), '', '64M', 10, 1024 * 1024,
                // /dev/null izinli: open_basedir dışındaki hedeflerin readlink'i boş döner,
                // bağlanan tanıtıcıyı gizli dosyadan ayırt etmek için hedef görünmeli.
                [base_path('tests/Support/workers'), base_path('vendor'), app_path(), '/proc', '/dev/null'],
            );
        } finally {
            fclose($handle);
            fclose($socket);
            @unlink($secret);
        }
        $probe = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame([], $probe['opened'], 'php://fd ile hiçbir tanıtıcı açılmamalı.');
        $this->assertNotContains('php', $probe['wrappers']);
        $this->assertNotEmpty($caller);
        foreach ($caller as $fd => $target) {
            // Çağıranın açık tuttuğu her numara alt süreçte /dev/null'a bağlanmış olmalı.
            $this->assertSame('/dev/null', $probe['targets'][$fd] ?? null, "Tanıtıcı {$fd} ({$target}) alt süreçte /dev/null'a bağlanmamış.");
        }
        // Devralınan tanıtıcı numarasını korur; yukarıdaki denetim her birinin /dev/null
        // olduğunu gösterir. Kalanlar alt sürecin kendi açtıklarıdır (betik, worker-guard,
        // eklentilerin eventfd'si) ve hiçbiri çağıranın bir kaynağını göstermemeli.
        // anon_inode hedefleri ("anon_inode:[eventfd]") örneği ayırt etmez, karşılaştırılmaz.
        $identifiable = array_filter($caller, fn ($t) => $t !== '/dev/null' && ! str_starts_with($t, 'anon_inode:'));
        foreach (array_diff_key($probe['targets'], $caller) as $fd => $target) {
            $this->assertNotContains($target, $identifiable, "Alt süreçteki tanıtıcı {$fd} çağıranın kaynağı: {$target}");
        }
        foreach (['-gizli.txt', 'socket:'] as $leak) {
            $this->assertEmpty(array_filter($probe['targets'], fn ($t) => str_contains($t, $leak)), "Alt süreçte {$leak} açık.");
        }
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function orphans(): array
    {
        return [
            'sınırsız çıktı' => ['late-flood', 64 * 1024],
            'sonsuz CPU' => ['spin', 64 * 1024],
            'sonsuz uyku' => ['sleep', 64 * 1024],
        ];
    }

    #[DataProvider('orphans')]
    public function test_orphaned_worker_stops_by_itself_when_the_caller_is_killed(string $worker, int $maxOutput): void
    {
        $this->requireLinux();
        $script = base_path("tests/Support/workers/{$worker}.php");
        $caller = new Process([PHP_BINARY, base_path('tests/Support/isolation-caller.php'), $this->temp, $script, (string) $maxOutput, '1']);
        $caller->setTimeout(60);
        $caller->start();

        $child = $this->waitFor(fn () => $this->processRunning($script), 10.0);
        $this->assertNotNull($child, 'Alt süreç başlamadı.');

        // Çağıran hiçbir temizlik yapamadan ölür; alt süreç sahipsiz kalır.
        $caller->stop(0, 9);
        $started = microtime(true);

        // Süre 1 sn: CPU sınırı 2 sn, gerçek süre alarmı 3 sn.
        $gone = $this->waitFor(fn () => $this->processRunning($script) === null ? true : null, 8.0);
        $this->assertTrue($gone ?? false, 'Sahipsiz alt süreç kendiliğinden bitmedi.');
        $this->assertLessThan(8.0, microtime(true) - $started);

        // Çıktı dosyası sınırın ötesine büyümez (çekirdeğin dosya boyutu sınırı).
        $limit = max($maxOutput, 256 * 1024) + 1;
        foreach ((array) glob($this->temp.DIRECTORY_SEPARATOR.'*') as $file) {
            $this->assertLessThanOrEqual($limit, filesize((string) $file));
        }
    }

    public function test_worker_refuses_to_run_without_the_requested_open_basedir(): void
    {
        $process = new Process([PHP_BINARY, '-d', 'financemaster.require_basedir=1', '-d', 'open_basedir=', base_path('bin/worker-guard.php')]);
        $process->run();

        $this->assertSame(70, $process->getExitCode());
        $this->assertStringContainsString('open_basedir', $process->getErrorOutput());
    }

    /** Alt sürecin kimliği; çalışmıyorsa (ya da zombi ise) null. */
    /**
     * Bu sürecin şu an açık tanıtıcıları (numara => hedef); listeyi okuyan
     * dizin tanıtıcısı okununca kapandığı için hedefsiz kalır ve atlanır.
     *
     * @return array<int, string>
     */
    private function openDescriptors(): array
    {
        $open = [];
        foreach ((array) scandir('/proc/self/fd') as $fd) {
            if (ctype_digit((string) $fd) && (int) $fd > 2 && ($target = @readlink("/proc/self/fd/{$fd}")) !== false) {
                $open[(int) $fd] = $target;
            }
        }

        return $open;
    }

    private function processRunning(string $script): ?int
    {
        foreach ((array) glob('/proc/[0-9]*') as $dir) {
            $cmdline = @file_get_contents($dir.'/cmdline');
            $stat = @file_get_contents($dir.'/stat');
            if ($cmdline === false || $stat === false || ! str_contains($cmdline, $script) || str_contains($cmdline, 'isolation-caller')) {
                continue;
            }
            // Durum alanı ")" sonrasındadır; Z: bitmiş ama biçilmemiş.
            $state = substr($stat, strrpos($stat, ')') + 2, 1);
            if ($state !== 'Z' && $state !== 'X') {
                return (int) basename((string) $dir);
            }
        }

        return null;
    }

    private function waitFor(callable $probe, float $seconds): mixed
    {
        $deadline = microtime(true) + $seconds;
        do {
            $value = $probe();
            if ($value !== null) {
                return $value;
            }
            usleep(50_000);
        } while (microtime(true) < $deadline);

        return null;
    }
}
