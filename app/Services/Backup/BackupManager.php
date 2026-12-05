<?php

namespace App\Services\Backup;

use App\Services\Backup\Contracts\DatabaseBackupDriver;
use App\Services\Backup\Contracts\FileArchiver;
use App\Services\Backup\Exceptions\BackupException;
use Carbon\CarbonImmutable;
use Closure;
use Generator;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Şifreli yedeklerin alınması, saklanması, doğrulanması ve geri yüklenmesi.
 *
 * Her yedek kendi klasöründedir (ör. `fm-20261205-033000`, UTC):
 *
 * - `database.sql.gz.fmbk`: veritabanı dökümü, gzip + şifreli
 * - `files.tar.gz.fmbk`: kullanıcı dosyaları (profil fotoğrafları), şifreli
 * - `manifest.sig`: manifestin imzası (APP_KEY'den türetilen HMAC)
 * - `manifest.json`: parçaların boyutu ve SHA-256 özeti, tablo sayıları
 *
 * Manifest en son yazılır: manifesti olmayan klasör yarım kalmış bir yedektir.
 * Düz metin hiçbir zaman diske yazılmaz; geçici dosyalar yalnızca şifreli
 * veri taşır.
 *
 * İmza, yedeğin bu uygulamadan geldiğini kanıtlar. Açık anahtarı ele geçiren
 * biri geçerli şifreli dosya üretebilir, ama imzasını üretemez; geri yükleme
 * de imzasız yedeği reddeder.
 */
class BackupManager
{
    public const FORMAT = 'financemaster-backup';

    public const VERSION = 1;

    public const DATABASE_PART = 'database.sql.gz.fmbk';

    public const FILES_PART = 'files.tar.gz.fmbk';

    public const MANIFEST = 'manifest.json';

    public const SIGNATURE = 'manifest.sig';

    private const NAME_PATTERN = '/^fm-\d{8}-\d{6}$/';

    private const PARTS = ['database' => self::DATABASE_PART, 'files' => self::FILES_PART];

    /** Yarım kalmış yedek klasörü bu süreden sonra temizlenir (o an yazılıyor olabilir). */
    private const INCOMPLETE_GRACE_HOURS = 6;

    public function __construct(
        private BackupCipher $cipher,
        private DatabaseBackupDriver $database,
        private FileArchiver $files,
    ) {}

    /**
     * Yeni bir yedek alır.
     *
     * @return array<string, mixed> Manifest.
     */
    public function create(): array
    {
        $publicKey = (string) config('backup.public_key');
        if ($publicKey === '') {
            throw new BackupException('BACKUP_PUBLIC_KEY tanımlı değil. Anahtar üretmek için: php artisan finance:backup:keygen --output=<dosya>');
        }
        $this->signingKeys(); // APP_KEY yoksa veri yazılmadan dur.

        $now = CarbonImmutable::now('UTC');
        $name = 'fm-'.$now->format('Ymd-His');
        $disk = $this->disk();
        if ($disk->exists($name)) {
            throw new BackupException("{$name} adlı yedek zaten var.");
        }

        try {
            $tables = $this->database->tableCounts();

            $parts = ['database' => $this->writePart($name, self::DATABASE_PART, $publicKey, function (Closure $write) {
                [$compress, $finish] = Gzip::encoder($write);
                $tail = '';
                $this->database->dump(function (string $chunk) use ($compress, &$tail) {
                    $compress($chunk);
                    $tail = substr($tail.$chunk, -512);
                });
                $finish();
                self::assertDumpCompleted($tail);
            })];

            if (config('backup.include_files')) {
                $parts['files'] = $this->writePart($name, self::FILES_PART, $publicKey,
                    fn (Closure $write) => $this->files->archive(storage_path('app/public'), $write));
            }

            $manifest = [
                'format' => self::FORMAT,
                'version' => self::VERSION,
                'name' => $name,
                'created_at' => $now->toIso8601String(),
                'app' => config('app.name'),
                'key_id' => $this->cipher->keyId($publicKey),
                'database' => [
                    'name' => $this->database->databaseName(),
                    'last_migration' => $this->lastMigration(),
                    'tables' => $tables,
                ],
                'parts' => $parts,
            ];

            $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
            $this->put("{$name}/".self::SIGNATURE, $this->sign($json)."\n");
            $this->put("{$name}/".self::MANIFEST, $json);
        } catch (Throwable $e) {
            $disk->deleteDirectory($name);
            throw $e;
        }

        return $manifest;
    }

    /**
     * Diskteki yedekler, yeniden eskiye.
     *
     * @return list<array{name: string, created_at: CarbonImmutable, bytes: int, complete: bool, files: bool}>
     */
    public function list(): array
    {
        $disk = $this->disk();
        $backups = [];
        foreach ($disk->directories() as $directory) {
            if (preg_match(self::NAME_PATTERN, $directory) !== 1) {
                continue;
            }

            $bytes = 0;
            foreach ($disk->files($directory) as $file) {
                $bytes += $disk->size($file);
            }

            $backups[] = [
                'name' => $directory,
                'created_at' => self::createdAt($directory),
                'bytes' => $bytes,
                'complete' => $disk->exists("{$directory}/".self::MANIFEST),
                'files' => $disk->exists("{$directory}/".self::FILES_PART),
            ];
        }

        usort($backups, fn (array $a, array $b) => $b['created_at'] <=> $a['created_at']);

        return $backups;
    }

    /**
     * Saklama süresi dolan yedekleri ve uzun süredir yarım kalanları siler.
     *
     * @return list<string> Silinen yedeklerin adları.
     */
    public function prune(): array
    {
        $backups = $this->list();
        $complete = [];
        foreach ($backups as $backup) {
            if ($backup['complete']) {
                $complete[$backup['name']] = $backup['created_at'];
            }
        }

        $keep = BackupRetention::keep(
            $complete,
            (int) config('backup.keep.daily'),
            (int) config('backup.keep.weekly'),
            (int) config('backup.keep.monthly'),
        );

        $staleBefore = CarbonImmutable::now('UTC')->subHours(self::INCOMPLETE_GRACE_HOURS);
        $deleted = [];
        foreach ($backups as $backup) {
            $expired = $backup['complete'] && ! in_array($backup['name'], $keep, true);
            $abandoned = ! $backup['complete'] && $backup['created_at']->lt($staleBefore);
            if ($expired || $abandoned) {
                $this->disk()->deleteDirectory($backup['name']);
                $deleted[] = $backup['name'];
            }
        }

        return $deleted;
    }

    /**
     * Yedeği hiçbir şeye dokunmadan baştan sona doğrular: imza, özetler,
     * şifre çözme, sıkıştırma ve dökümün tamamlanmış olması.
     *
     * @return array<string, mixed> Manifest.
     */
    public function verify(string $name, string $keyPair, bool $allowUnsigned = false): array
    {
        $manifest = $this->readManifest($name, $keyPair, $allowUnsigned);

        $paths = [];
        try {
            foreach (array_keys($manifest['parts']) as $part) {
                $paths[$part] = $this->fetchPart($name, $part, $manifest);
                $this->checkPart($part, $paths[$part], $keyPair);
            }
        } finally {
            array_map(fn (string $path) => @unlink($path), $paths);
        }

        return $manifest;
    }

    /**
     * Yedeği geri yükler. Hiçbir şeye dokunmadan önce gereken bütün parçalar
     * tam olarak doğrulanır; doğrulama geçmezse veritabanı ve dosyalar olduğu
     * gibi kalır.
     *
     * @param  string|null  $database  Başka bir veritabanına (geri yükleme provası); null: canlı veritabanı.
     * @param  bool  $withFiles  Kullanıcı dosyaları da geri yüklensin mi (yalnızca canlı veritabanına yüklerken).
     * @return array{manifest: array<string, mixed>, database: string, counts: array<string, int>, previous_files: string|null}
     */
    public function restore(string $name, string $keyPair, ?string $database = null, bool $withFiles = true, bool $allowUnsigned = false): array
    {
        $manifest = $this->readManifest($name, $keyPair, $allowUnsigned);
        $target = $database ?? $this->database->databaseName();
        MysqlBackupDriver::assertDatabaseName($target);
        $live = $target === $this->database->databaseName();

        $parts = ['database'];
        if ($live && $withFiles && isset($manifest['parts']['files'])) {
            $parts[] = 'files';
        }

        $paths = [];
        try {
            foreach ($parts as $part) {
                $paths[$part] = $this->fetchPart($name, $part, $manifest);
                $this->checkPart($part, $paths[$part], $keyPair);
            }

            $this->database->restore(Gzip::decode($this->decryptFile($paths['database'], $keyPair)), $target);

            $previousFiles = isset($paths['files'])
                ? $this->files->restore($this->decryptFile($paths['files'], $keyPair), storage_path('app/public'))
                : null;
        } finally {
            array_map(fn (string $path) => @unlink($path), $paths);
        }

        return [
            'manifest' => $manifest,
            'database' => $target,
            'counts' => $this->database->tableCounts($target),
            'previous_files' => $previousFiles,
        ];
    }

    public static function assertName(string $name): void
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new BackupException("Geçersiz yedek adı: {$name} (ör. fm-20261205-033000).");
        }
    }

    /**
     * Manifesti okur, imzasını ve biçimini denetler, yedeğin verilen anahtarla
     * şifrelenip şifrelenmediğine bakar.
     *
     * @return array<string, mixed>
     */
    private function readManifest(string $name, string $keyPair, bool $allowUnsigned): array
    {
        self::assertName($name);
        $disk = $this->disk();
        if (! $disk->exists("{$name}/".self::MANIFEST)) {
            throw new BackupException("{$name} adlı tamamlanmış bir yedek yok.");
        }

        $json = (string) $disk->get("{$name}/".self::MANIFEST);
        $signature = $disk->exists("{$name}/".self::SIGNATURE) ? trim((string) $disk->get("{$name}/".self::SIGNATURE)) : '';
        if (! $this->signatureMatches($json, $signature) && ! $allowUnsigned) {
            throw new BackupException('Manifest imzası doğrulanamadı: yedek bu uygulamanın anahtarıyla (APP_KEY ya da APP_PREVIOUS_KEYS) imzalanmamış ya da değiştirilmiş.');
        }

        $manifest = json_decode($json, true);
        if (! is_array($manifest) || ($manifest['format'] ?? null) !== self::FORMAT || ($manifest['version'] ?? null) !== self::VERSION) {
            throw new BackupException('Manifest okunamadı ya da desteklenmeyen sürüm.');
        }
        if (! is_array($manifest['parts'] ?? null) || ! isset($manifest['parts']['database'])) {
            throw new BackupException('Manifestte veritabanı parçası yok.');
        }
        foreach ($manifest['parts'] as $part => $info) {
            if (! isset(self::PARTS[$part]) || ! is_array($info)
                || preg_match('/^[0-9a-f]{64}$/', (string) ($info['sha256'] ?? '')) !== 1
                || ! is_int($info['bytes'] ?? null)) {
                throw new BackupException('Manifestteki parça bilgisi geçersiz.');
            }
        }

        $keyId = $this->cipher->keyId($this->cipher->publicKeyOf($keyPair));
        if (($manifest['key_id'] ?? null) !== $keyId) {
            throw new BackupException("Bu yedek başka bir anahtarla şifrelenmiş (yedek: {$manifest['key_id']}, verilen anahtar: {$keyId}).");
        }

        return $manifest;
    }

    /**
     * Parçayı geçici bir dosyaya indirir ve boyutunu ve özetini manifestle
     * karşılaştırır. Dönen dosyayı çağıran siler.
     *
     * @param  array<string, mixed>  $manifest
     */
    private function fetchPart(string $name, string $part, array $manifest): string
    {
        $path = "{$name}/".self::PARTS[$part];
        $stream = $this->disk()->readStream($path);
        if (! is_resource($stream)) {
            throw new BackupException("Yedek parçası okunamadı: {$path}");
        }

        $local = $this->tempFile();
        $out = fopen($local, 'wb');
        try {
            if ($out === false || stream_copy_to_stream($stream, $out) === false) {
                throw new BackupException("Yedek parçası kopyalanamadı: {$path}");
            }
        } catch (Throwable $e) {
            @unlink($local);
            throw $e;
        } finally {
            is_resource($out) && fclose($out);
            fclose($stream);
        }

        $expected = $manifest['parts'][$part];
        if (filesize($local) !== $expected['bytes'] || ! hash_equals($expected['sha256'], (string) hash_file('sha256', $local))) {
            @unlink($local);
            throw new BackupException("Yedek parçası manifestle uyuşmuyor (boyut ya da özet): {$path}");
        }

        return $local;
    }

    /** Parçanın tamamını çözüp açarak doğrular; çıktı hiçbir yere yazılmaz. */
    private function checkPart(string $part, string $path, string $keyPair): void
    {
        $tail = '';
        foreach (Gzip::decode($this->decryptFile($path, $keyPair)) as $chunk) {
            $tail = substr($tail.$chunk, -512);
        }

        if ($part === 'database') {
            self::assertDumpCompleted($tail);
        }
    }

    /** @return Generator<int, string> */
    private function decryptFile(string $path, string $keyPair): Generator
    {
        $in = fopen($path, 'rb');
        if ($in === false) {
            throw new BackupException('Geçici yedek dosyası açılamadı.');
        }

        try {
            yield from $this->cipher->decrypt($in, $keyPair);
        } finally {
            fclose($in);
        }
    }

    /**
     * Bir parçayı şifreleyerek geçici dosyaya, oradan diske yazar.
     *
     * @param  Closure(Closure(string): void): void  $produce
     * @return array{bytes: int, sha256: string}
     */
    private function writePart(string $name, string $file, string $publicKey, Closure $produce): array
    {
        $local = $this->tempFile();
        $out = fopen($local, 'w+b');
        if ($out === false) {
            @unlink($local);
            throw new BackupException('Geçici yedek dosyası açılamadı.');
        }

        try {
            $encryptor = $this->cipher->encryptor($out, $publicKey);
            $produce(fn (string $chunk) => $encryptor->write($chunk));
            $encryptor->close();
            fflush($out);
            rewind($out);

            $info = ['bytes' => (int) filesize($local), 'sha256' => (string) hash_file('sha256', $local)];
            if ($this->disk()->writeStream("{$name}/{$file}", $out) === false) {
                throw new BackupException("Yedek parçası diske yazılamadı: {$name}/{$file}");
            }

            return $info;
        } finally {
            if (is_resource($out)) {
                fclose($out);
            }
            @unlink($local);
        }
    }

    private function put(string $path, string $contents): void
    {
        if ($this->disk()->put($path, $contents) === false) {
            throw new BackupException("Yedek diske yazılamadı: {$path}");
        }
    }

    private function tempFile(): string
    {
        $directory = storage_path('app/backup-tmp');
        File::ensureDirectoryExists($directory, 0700);
        $path = tempnam($directory, 'fm');
        if ($path === false) {
            throw new BackupException('Geçici dosya oluşturulamadı.');
        }

        return $path;
    }

    private function sign(string $json): string
    {
        return hash_hmac('sha256', $json, $this->signingKeys()[0]);
    }

    private function signatureMatches(string $json, string $signature): bool
    {
        if (preg_match('/^[0-9a-f]{64}$/', $signature) !== 1) {
            return false;
        }

        foreach ($this->signingKeys() as $key) {
            if (hash_equals(hash_hmac('sha256', $json, $key), $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Manifest imzası için APP_KEY'den (ve döndürülmüş eski anahtarlardan)
     * türetilen anahtarlar. APP_KEY'in kendisi doğrudan kullanılmaz.
     *
     * @return non-empty-list<string>
     */
    private function signingKeys(): array
    {
        $appKey = (string) config('app.key');
        if ($appKey === '') {
            throw new BackupException('APP_KEY tanımlı değil; yedek imzalanamaz.');
        }

        $keys = [$appKey];
        foreach ((array) config('app.previous_keys') as $previous) {
            if (is_string($previous) && $previous !== '') {
                $keys[] = $previous;
            }
        }

        return array_map(fn (string $key) => hash_hmac('sha256', 'financemaster-backup-manifest-v1', $key, true), $keys);
    }

    private function lastMigration(): ?string
    {
        $table = (string) (config('database.migrations.table') ?? 'migrations');
        $migration = DB::table($table)->orderByDesc('id')->value('migration');

        return is_string($migration) ? $migration : null;
    }

    private static function assertDumpCompleted(string $tail): void
    {
        if (! str_contains($tail, '-- Dump completed')) {
            throw new BackupException('Veritabanı dökümü eksik: "Dump completed" satırı yok.');
        }
    }

    private static function createdAt(string $name): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Ymd-His', substr($name, 3), 'UTC')
            ?: throw new BackupException("Geçersiz yedek adı: {$name}");
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('backup.disk'));
    }
}
