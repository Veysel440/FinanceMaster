<?php

namespace Tests\Feature\Console;

use App\Notifications\BackupFailedNotification;
use App\Services\Backup\BackupCipher;
use App\Services\Backup\BackupManager;
use App\Services\Backup\Contracts\DatabaseBackupDriver;
use App\Services\Backup\Contracts\FileArchiver;
use App\Services\Backup\Exceptions\BackupException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\Support\Backup\FakeDatabaseDriver;
use Tests\Support\Backup\FakeFileArchiver;
use Tests\TestCase;

#[RequiresPhpExtension('sodium')]
class BackupTest extends TestCase
{
    use RefreshDatabase;

    private FakeDatabaseDriver $database;

    private FakeFileArchiver $files;

    private Filesystem $disk;

    /** @var array{public: string, secret: string} */
    private array $keys;

    private string $keyFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(3, 30));

        $this->keys = app(BackupCipher::class)->generateKeyPair();
        config(['backup.public_key' => $this->keys['public'], 'backup.disk' => 'backups', 'backup.include_files' => true, 'backup.alert_email' => null]);
        $this->disk = Storage::fake('backups');

        $this->database = new FakeDatabaseDriver;
        $this->files = new FakeFileArchiver;
        $this->app->instance(DatabaseBackupDriver::class, $this->database);
        $this->app->instance(FileArchiver::class, $this->files);

        $this->keyFile = (string) tempnam(sys_get_temp_dir(), 'fmkey');
        file_put_contents($this->keyFile, $this->keys['secret']."\n");
        @chmod($this->keyFile, 0600);
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
        parent::tearDown();
    }

    private function manager(): BackupManager
    {
        return app(BackupManager::class);
    }

    /** @return array<string, mixed> */
    private function backup(): array
    {
        $manifest = $this->manager()->create();
        $this->travel(1)->seconds();

        return $manifest;
    }

    private function flipByte(string $path, int $offset): void
    {
        $bytes = $this->disk->get($path);
        $bytes[$offset] = chr(ord($bytes[$offset]) ^ 0x01);
        $this->disk->put($path, $bytes);
    }

    public function test_backup_writes_encrypted_parts_and_signed_manifest(): void
    {
        $this->artisan('finance:backup')->assertSuccessful()->expectsOutputToContain('Yedek alındı: fm-20261205-033000');

        $name = 'fm-20261205-033000';
        $this->assertEqualsCanonicalizing(
            ["{$name}/database.sql.gz.fmbk", "{$name}/files.tar.gz.fmbk", "{$name}/manifest.json", "{$name}/manifest.sig"],
            $this->disk->files($name),
        );

        $manifest = json_decode($this->disk->get("{$name}/manifest.json"), true);
        $this->assertSame('financemaster-backup', $manifest['format']);
        $this->assertSame(['transactions' => 12, 'users' => 4000], $manifest['database']['tables']);
        $this->assertSame(app(BackupCipher::class)->keyId($this->keys['public']), $manifest['key_id']);
        $this->assertNotNull($manifest['database']['last_migration']);
        foreach (['database' => 'database.sql.gz.fmbk', 'files' => 'files.tar.gz.fmbk'] as $part => $file) {
            $raw = $this->disk->get("{$name}/{$file}");
            $this->assertSame(strlen($raw), $manifest['parts'][$part]['bytes']);
            $this->assertSame(hash('sha256', $raw), $manifest['parts'][$part]['sha256']);
            $this->assertStringStartsWith('FMBK', $raw);
        }

        // Düz metin yedekte de geçici klasörde de kalmaz.
        $this->assertStringNotContainsString(FakeDatabaseDriver::MARKER, $this->disk->get("{$name}/database.sql.gz.fmbk"));
        $this->assertSame([], glob(storage_path('app/backup-tmp/*')) ?: []);
    }

    public function test_backup_fails_cleanly_without_public_key(): void
    {
        config(['backup.public_key' => null]);

        $this->artisan('finance:backup')->assertFailed()->expectsOutputToContain('BACKUP_PUBLIC_KEY');
        $this->assertSame([], $this->disk->allFiles());
    }

    public function test_incomplete_dump_leaves_no_backup_and_alerts(): void
    {
        Notification::fake();
        config(['backup.alert_email' => 'yonetici@example.test']);
        $this->database->complete = false;

        $this->artisan('finance:backup')->assertFailed()->expectsOutputToContain('Dump completed');

        $this->assertSame([], $this->disk->allFiles(), 'Yarım yedek diskte kalmamalı.');
        Notification::assertSentOnDemand(BackupFailedNotification::class,
            fn ($n, $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'yonetici@example.test' && str_contains($n->reason, 'Dump completed'));
    }

    public function test_files_can_be_left_out(): void
    {
        config(['backup.include_files' => false]);

        $manifest = $this->backup();

        $this->assertSame(['database'], array_keys($manifest['parts']));
        $this->assertFalse($this->disk->exists("{$manifest['name']}/files.tar.gz.fmbk"));
    }

    public function test_verify_and_restore_round_trip(): void
    {
        $name = $this->backup()['name'];

        $this->artisan('finance:backup:restore', ['name' => $name, '--key-file' => $this->keyFile, '--verify-only' => true])
            ->assertSuccessful()->expectsOutputToContain('sağlam');
        $this->assertSame([], $this->database->restored, 'Doğrulama hiçbir şeye dokunmamalı.');

        $this->artisan('finance:backup:restore', ['name' => $name, '--key-file' => $this->keyFile, '--force' => true, '--no-safety-backup' => true])
            ->assertSuccessful();

        $this->assertSame($this->database->sql."-- Dump completed on 2026-12-05  3:30:00\n", $this->database->restored['finance_test']);
        $this->assertSame(FakeFileArchiver::CONTENT, $this->files->restored);
    }

    public function test_restore_drill_uses_another_database_and_leaves_files_alone(): void
    {
        $name = $this->backup()['name'];

        $this->artisan('finance:backup:restore', ['name' => $name, '--key-file' => $this->keyFile, '--database' => 'finance_drill'])
            ->assertSuccessful()->expectsOutputToContain('Prova veritabanı finance_drill');

        $this->assertArrayHasKey('finance_drill', $this->database->restored);
        $this->assertArrayNotHasKey('finance_test', $this->database->restored);
        $this->assertNull($this->files->restored);
        $this->assertCount(1, $this->manager()->list(), 'Provada güvenlik yedeği alınmaz.');
    }

    public function test_live_restore_takes_a_safety_backup_first(): void
    {
        $name = $this->backup()['name'];

        $this->artisan('finance:backup:restore', ['name' => $name, '--key-file' => $this->keyFile, '--force' => true])
            ->assertSuccessful()->expectsOutputToContain('Güvenlik yedeği: fm-20261205-033001');

        $this->assertCount(2, $this->manager()->list());
    }

    public function test_live_restore_needs_confirmation(): void
    {
        $name = $this->backup()['name'];

        $this->artisan('finance:backup:restore', ['name' => $name, '--key-file' => $this->keyFile])
            ->expectsConfirmation('Devam edilsin mi?', 'no')
            ->assertFailed();

        $this->assertSame([], $this->database->restored);
        $this->assertCount(1, $this->manager()->list());
    }

    public function test_latest_backup_is_used_when_no_name_given(): void
    {
        $this->backup();
        $latest = $this->backup()['name'];

        $this->artisan('finance:backup:restore', ['--key-file' => $this->keyFile, '--verify-only' => true])
            ->assertSuccessful()->expectsOutputToContain("{$latest} sağlam");
    }

    public function test_tampered_part_is_rejected_before_anything_is_touched(): void
    {
        $name = $this->backup()['name'];
        $this->flipByte("{$name}/database.sql.gz.fmbk", 500);

        $this->artisan('finance:backup:restore', ['name' => $name, '--key-file' => $this->keyFile, '--force' => true, '--no-safety-backup' => true])
            ->assertFailed()->expectsOutputToContain('manifestle uyuşmuyor');

        $this->assertSame([], $this->database->restored);
        $this->assertNull($this->files->restored);
    }

    public function test_edited_manifest_breaks_the_signature(): void
    {
        $name = $this->backup()['name'];
        $path = "{$name}/database.sql.gz.fmbk";
        $this->flipByte($path, 500);

        // Saldırgan değiştirdiği dosyanın özetini manifeste yazar: imza tutmaz.
        $manifest = json_decode($this->disk->get("{$name}/manifest.json"), true);
        $manifest['parts']['database']['sha256'] = hash('sha256', $this->disk->get($path));
        $this->disk->put("{$name}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT));

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('imzası doğrulanamadı');
        $this->manager()->verify($name, $this->keys['secret']);
    }

    public function test_without_signature_check_encryption_still_catches_tampering(): void
    {
        $name = $this->backup()['name'];
        $path = "{$name}/database.sql.gz.fmbk";
        $this->flipByte($path, 500);
        $manifest = json_decode($this->disk->get("{$name}/manifest.json"), true);
        $manifest['parts']['database']['sha256'] = hash('sha256', $this->disk->get($path));
        $this->disk->put("{$name}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT));

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('doğrulanamadı: dosya değiştirilmiş');
        $this->manager()->verify($name, $this->keys['secret'], allowUnsigned: true);
    }

    public function test_backup_signed_with_previous_app_key_is_accepted(): void
    {
        $name = $this->backup()['name'];
        $old = config('app.key');
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => [$old]]);

        $this->assertSame($name, $this->manager()->verify($name, $this->keys['secret'])['name']);

        config(['app.previous_keys' => []]);
        $this->expectException(BackupException::class);
        $this->manager()->verify($name, $this->keys['secret']);
    }

    public function test_wrong_key_is_reported_clearly(): void
    {
        $name = $this->backup()['name'];
        file_put_contents($this->keyFile, app(BackupCipher::class)->generateKeyPair()['secret']);

        $this->artisan('finance:backup:restore', ['name' => $name, '--key-file' => $this->keyFile, '--verify-only' => true])
            ->assertFailed()->expectsOutputToContain('başka bir anahtarla şifrelenmiş');
    }

    public function test_backup_names_cannot_escape_the_backup_disk(): void
    {
        foreach (['../../.env', 'fm-20261205-033000/../x', 'fm-1'] as $name) {
            $this->artisan('finance:backup:restore', ['name' => $name, '--key-file' => $this->keyFile, '--verify-only' => true])
                ->assertFailed()->expectsOutputToContain('Geçersiz yedek adı');
        }
    }

    public function test_restore_needs_key_file(): void
    {
        $name = $this->backup()['name'];

        $this->artisan('finance:backup:restore', ['name' => $name, '--verify-only' => true])
            ->assertFailed()->expectsOutputToContain('--key-file');
    }

    public function test_prune_applies_retention_and_cleans_abandoned_backups(): void
    {
        config(['backup.keep.daily' => 3, 'backup.keep.weekly' => 0, 'backup.keep.monthly' => 0]);
        $names = [];
        foreach (range(1, 5) as $_) {
            $names[] = $this->backup()['name'];
            $this->travel(1)->days();
        }
        $this->disk->put('fm-20261101-000000/database.sql.gz.fmbk', 'yarım');   // eski ve yarım
        $recentPartial = 'fm-'.now()->utc()->format('Ymd-His');
        $this->disk->put("{$recentPartial}/database.sql.gz.fmbk", 'yazılıyor');  // az önce başlamış
        $this->disk->put('baska-klasor/dosya', 'dokunma');

        $deleted = $this->manager()->prune();

        $this->assertEqualsCanonicalizing([$names[0], $names[1], 'fm-20261101-000000'], $deleted);
        $this->assertTrue($this->disk->exists("{$recentPartial}/database.sql.gz.fmbk"));
        $this->assertTrue($this->disk->exists('baska-klasor/dosya'));
    }

    public function test_list_command_shows_backups_and_fails_when_none(): void
    {
        $this->artisan('finance:backup:list')->assertFailed();

        $this->backup();
        $this->artisan('finance:backup:list')->assertSuccessful()->expectsOutputToContain('fm-20261205-033000');
    }

    public function test_keygen_writes_secret_only_to_file_and_never_overwrites(): void
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fm-keygen-'.uniqid().'.key';

        try {
            $this->artisan('finance:backup:keygen', ['--output' => $path])
                ->assertSuccessful()
                ->expectsOutputToContain('BACKUP_PUBLIC_KEY=');

            $secret = trim((string) file_get_contents($path));
            $this->assertSame(64, strlen((string) base64_decode($secret, true)));
            if (DIRECTORY_SEPARATOR === '/') {
                $this->assertSame(0600, fileperms($path) & 0777);
            }

            $this->artisan('finance:backup:keygen', ['--output' => $path])->assertFailed();
            $this->assertSame($secret, trim((string) file_get_contents($path)));

            // Üretilen çift gerçekten birlikte çalışır.
            config(['backup.public_key' => app(BackupCipher::class)->publicKeyOf($secret)]);
            $name = $this->backup()['name'];
            $this->manager()->verify($name, $secret);
        } finally {
            @unlink($path);
        }
    }

    public function test_keygen_does_not_print_the_secret(): void
    {
        $this->artisan('finance:backup:keygen')->assertFailed()->expectsOutputToContain('--output');
    }
}
