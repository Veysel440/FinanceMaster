<?php

namespace Tests\Feature\Console;

use App\Services\Import\Isolation\ImportTempFiles;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Ayrıştırmanın geçici dosyaları (ADR 0031): ayrı ve yalnızca sahibine açık
 * dizin, süre bazlı temizlik, etkin dosyanın korunması.
 */
class ImportTempFilesTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = storage_path('framework/testing/import-tmp-'.bin2hex(random_bytes(4)));
        config(['imports.temp_directory' => $this->directory, 'imports.temp_max_age_minutes' => 10]);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->directory)) {
            foreach ((array) scandir($this->directory) as $file) {
                if ($file !== '.' && $file !== '..') {
                    @unlink($this->directory.DIRECTORY_SEPARATOR.$file);
                }
            }
            @rmdir($this->directory);
        }
        parent::tearDown();
    }

    /** @return array{0: string, 1: resource} */
    private function file(ImportTempFiles $files, int $ageSeconds, bool $hold): array
    {
        [$path, $handle] = $files->create();
        fwrite($handle, 'PK'.str_repeat('x', 100));
        fflush($handle);
        if ($hold) {
            $files->hold($handle);
        } else {
            fclose($handle);
        }
        touch($path, time() - $ageSeconds);

        return [$path, $handle];
    }

    public function test_only_old_and_unheld_files_are_pruned(): void
    {
        $files = new ImportTempFiles($this->directory);
        [$stale] = $this->file($files, 3600, hold: false);
        [$active, $handle] = $this->file($files, 3600, hold: true);
        [$fresh] = $this->file($files, 60, hold: false);
        // Bize ait olmayan bir dosya (önek farklı) dokunulmadan kalır.
        file_put_contents($foreign = $this->directory.DIRECTORY_SEPARATOR.'baska.txt', 'x');
        touch($foreign, time() - 3600);

        $this->artisan('finance:import:prune-temp')->expectsOutput('geçici ekstre dosyası: 1 silindi')->assertSuccessful();

        $this->assertFileDoesNotExist($stale);
        $this->assertFileExists($active, 'Etkin ayrıştırmanın dosyası silinmemeli.');
        $this->assertFileExists($fresh);
        $this->assertFileExists($foreign);

        // Ayrıştırma bitip kilit bırakılınca eski dosya da temizlenir.
        $files->remove($active, $handle);
        $this->assertFileDoesNotExist($active);
    }

    public function test_file_left_by_a_killed_process_is_pruned_after_the_age_limit(): void
    {
        // Ham dosyayı yazıp kilidi tutan süreç SIGKILL ile öldürülür: ne
        // finally ne kapanış işlevi çalışır, dosya kalır, kilit düşer.
        $script = <<<'PHP'
            require $argv[1].'/vendor/autoload.php';
            $files = new App\Services\Import\Isolation\ImportTempFiles($argv[2]);
            [$path, $handle] = $files->create();
            fwrite($handle, 'PK ham ekstre');
            fflush($handle);
            $files->hold($handle);
            echo $path, "\n";
            sleep(300);
            PHP;
        $process = new Process([PHP_BINARY, '-r', $script, base_path(), $this->directory]);
        $process->setTimeout(60);
        $process->start();
        $process->waitUntil(fn ($type, $out) => str_contains($out, "\n"));
        $path = trim($process->getOutput());

        $files = new ImportTempFiles($this->directory);
        touch($path, time() - 3600);
        $this->assertSame(0, $files->prune(600), 'Süreç yaşarken dosya kilitli: silinmemeli.');

        $process->stop(0, 9);
        $this->assertFileExists($path);
        $this->assertSame(1, $files->prune(600));
        $this->assertFileDoesNotExist($path);
    }

    public function test_directory_and_files_are_private_to_the_owner(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('POSIX izin bitleri Windows\'ta yok; Linux CI denetler.');
        }

        $files = new ImportTempFiles($this->directory);
        [$path, $handle] = $files->create();
        clearstatcache();
        $this->assertSame('0700', substr(sprintf('%o', fileperms($this->directory)), -4));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
        $this->assertSame(posix_geteuid(), fileowner($path));
        $files->remove($path, $handle);

        // Başkasına açılmış kendi dizinimiz daraltılır.
        chmod($this->directory, 0777);
        [$path, $handle] = $files->create();
        clearstatcache();
        $this->assertSame('0700', substr(sprintf('%o', fileperms($this->directory)), -4));
        $files->remove($path, $handle);
    }

    public function test_symlinked_directory_is_refused(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Sembolik bağ Windows\'ta yönetici yetkisi ister; Linux CI denetler.');
        }

        $target = $this->directory.'-hedef';
        mkdir($target, 0700);
        symlink($target, $this->directory);
        try {
            (new ImportTempFiles($this->directory))->create();
            $this->fail('Sembolik bağlı dizine yazılmamalı.');
        } catch (RuntimeException $e) {
            $this->assertSame('Geçici dizin güvenli değil.', $e->getMessage());
        } finally {
            $written = array_values(array_diff((array) scandir($target), ['.', '..']));
            unlink($this->directory);
            @rmdir($target);
        }
        $this->assertSame([], $written, 'Bağın gösterdiği yere dosya yazılmamalı.');
    }
}
