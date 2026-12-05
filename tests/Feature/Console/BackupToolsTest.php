<?php

namespace Tests\Feature\Console;

use App\Services\Backup\Exceptions\BackupException;
use App\Services\Backup\MysqlBackupDriver;
use App\Services\Backup\StreamingProcess;
use App\Services\Backup\TarFileArchiver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

/**
 * Gerçek araçlarla (tar, mysqldump, mysql) uçtan uca denemeler. Araç yoksa
 * atlanır; CI'da ve Docker imajında çalışır.
 */
class BackupToolsTest extends TestCase
{
    private string $work;

    protected function setUp(): void
    {
        parent::setUp();
        $this->work = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fm-tools-'.uniqid();
        File::ensureDirectoryExists($this->work);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->work);
        parent::tearDown();
    }

    private function requireBinary(string $key): void
    {
        $binary = (string) config("backup.binaries.{$key}");
        if ((new ExecutableFinder)->find($binary) === null) {
            $this->markTestSkipped("{$binary} bulunamadı.");
        }
    }

    /** @return list<string> */
    private function collect(\Closure $produce): array
    {
        $chunks = [];
        $produce(function (string $chunk) use (&$chunks) {
            $chunks[] = $chunk;
        });

        return $chunks;
    }

    public function test_tar_round_trip_replaces_directory_and_keeps_the_old_one(): void
    {
        $this->requireBinary('tar');
        $source = $this->work.'/source/public';
        File::ensureDirectoryExists($source.'/profile-photos');
        File::put($source.'/profile-photos/a.jpg', 'fotoğraf-a');
        File::put($source.'/.gitignore', "*\n");

        $archiver = new TarFileArchiver;
        $archive = $this->collect(fn ($sink) => $archiver->archive($source, $sink));

        $target = $this->work.'/target/public';
        File::ensureDirectoryExists($target);
        File::put($target.'/eski.txt', 'eski');

        $previous = $archiver->restore($archive, $target);

        $this->assertSame('fotoğraf-a', File::get($target.'/profile-photos/a.jpg'));
        $this->assertFileDoesNotExist($target.'/eski.txt');
        $this->assertSame('eski', File::get($previous.'/eski.txt'));
        $this->assertSame([], glob($this->work.'/target/.restore-*') ?: [], 'Geçici klasör kalmamalı.');
    }

    public function test_archive_with_unexpected_top_level_entry_is_rejected(): void
    {
        $this->requireBinary('tar');
        $source = $this->work.'/evil';
        File::ensureDirectoryExists($source.'/public');
        File::put($source.'/public/ok.txt', 'ok');
        File::put($source.'/.env', 'APP_KEY=saldirgan');

        // Arşiv "public" yanında başka bir öğe taşıyor.
        $archive = $this->collect(fn ($sink) => StreamingProcess::run(
            [(string) config('backup.binaries.tar'), '-czf', '-', '-C', $source, 'public', '.env'], onOutput: $sink));

        $target = $this->work.'/live/public';
        File::ensureDirectoryExists($target);
        File::put($target.'/mevcut.txt', 'mevcut');

        try {
            (new TarFileArchiver)->restore($archive, $target);
            $this->fail('Beklenmeyen içerik kabul edildi.');
        } catch (BackupException $e) {
            $this->assertStringContainsString('beklenmeyen içerik', $e->getMessage());
        }

        $this->assertSame('mevcut', File::get($target.'/mevcut.txt'), 'Canlı klasöre dokunulmamalı.');
        $this->assertFileDoesNotExist($this->work.'/live/.env');
    }

    public function test_symlinks_in_archive_are_rejected(): void
    {
        $this->requireBinary('tar');
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Sembolik bağ oluşturmak Windows\'ta yönetici yetkisi ister.');
        }

        $source = $this->work.'/links';
        File::ensureDirectoryExists($source.'/public');
        symlink('/etc/passwd', $source.'/public/passwd');
        $archive = $this->collect(fn ($sink) => (new TarFileArchiver)->archive($source.'/public', $sink));

        $target = $this->work.'/live2/public';
        File::ensureDirectoryExists($target);

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('izin verilmeyen');
        (new TarFileArchiver)->restore($archive, $target);
    }

    public function test_mysqldump_round_trip_into_another_database(): void
    {
        $this->requireBinary('dump');
        $this->requireBinary('client');
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MySQL/MariaDB gerekir.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $driver = new MysqlBackupDriver;
        $copy = $driver->databaseName().'_restore_check';
        DB::statement("CREATE DATABASE IF NOT EXISTS `{$copy}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        try {
            $chunks = $this->collect(fn ($sink) => $driver->dump($sink));
            $sql = implode('', $chunks);
            $this->assertStringContainsString('-- Dump completed', $sql);
            $this->assertStringContainsString('CREATE TABLE `migrations`', $sql);

            $driver->restore($chunks, $copy);
            $first = $driver->tableCounts($copy);

            // İkinci yükleme önce tabloları siler: sonuç aynı kalır, çift satır oluşmaz.
            $driver->restore($chunks, $copy);
            $second = $driver->tableCounts($copy);

            $this->assertSame($driver->tableCounts(), $first);
            $this->assertSame($first, $second);
            $this->assertGreaterThan(0, $first['migrations']);
        } finally {
            DB::statement("DROP DATABASE IF EXISTS `{$copy}`");
        }
    }

    public function test_restore_into_missing_database_is_refused_clearly(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MySQL/MariaDB gerekir.');
        }

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('veritabanı yok');
        (new MysqlBackupDriver)->restore(['SELECT 1;'], 'olmayan_veritabani_'.bin2hex(random_bytes(4)));
    }

    public function test_wrong_database_password_fails_without_leaking_it(): void
    {
        $this->requireBinary('dump');
        $connection = (string) config('database.default');
        config(["database.connections.{$connection}.password" => 'yanlis-parola-123']);

        try {
            (new MysqlBackupDriver)->dump(fn () => null);
            $this->fail('Yanlış parolayla döküm alındı.');
        } catch (BackupException $e) {
            $this->assertStringNotContainsString('yanlis-parola-123', $e->getMessage());
        }
    }

    public function test_database_names_are_validated(): void
    {
        foreach (['finance; DROP DATABASE x', 'a`b', '', str_repeat('a', 65)] as $name) {
            try {
                MysqlBackupDriver::assertDatabaseName($name);
                $this->fail("Kabul edildi: {$name}");
            } catch (BackupException) {
                $this->addToAssertionCount(1);
            }
        }
        MysqlBackupDriver::assertDatabaseName('finance_restore_check');
    }
}
