<?php

namespace App\Console\Commands\Backup;

use App\Services\Backup\BackupManager;
use App\Services\Backup\Contracts\DatabaseBackupDriver;
use App\Services\Backup\Exceptions\BackupException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Yedeği doğrular ya da geri yükler.
 *
 * - `--verify-only`: hiçbir şeye dokunmadan baştan sona doğrular.
 * - `--database=<ad>`: başka bir veritabanına yükler (geri yükleme provası);
 *   canlı veri ve dosyalar etkilenmez.
 * - Seçenek yoksa canlı veritabanının yerine yazar. Önce onay istenir ve
 *   o anki durumun güvenlik yedeği alınır.
 */
class RestoreBackup extends Command
{
    protected $signature = 'finance:backup:restore
        {name? : Yedeğin adı (boşsa en yeni tam yedek)}
        {--key-file= : Gizli anahtar dosyası (finance:backup:keygen ile üretilen)}
        {--database= : Başka bir veritabanına yükle (prova)}
        {--verify-only : Yalnızca doğrula, hiçbir şeyi değiştirme}
        {--no-files : Kullanıcı dosyalarını geri yükleme}
        {--no-safety-backup : Canlı geri yüklemeden önce güvenlik yedeği alma}
        {--allow-unsigned : İmzası doğrulanamayan yedeği kabul et (APP_KEY kaybolduysa)}
        {--force : Onay sorma}';

    protected $description = 'Şifreli yedeği doğrular ya da geri yükler';

    public function handle(BackupManager $backups, DatabaseBackupDriver $database): int
    {
        try {
            $keyPair = $this->readKeyFile();
            $name = $this->argument('name') ?: $this->latest($backups);
            BackupManager::assertName($name);
            $allowUnsigned = (bool) $this->option('allow-unsigned');
            if ($allowUnsigned) {
                $this->warn('İmza denetimi kapalı: yalnızca kaynağından emin olduğunuz bir yedekte kullanın.');
            }

            if ($this->option('verify-only')) {
                $this->line("{$name} doğrulanıyor…");
                $manifest = $backups->verify($name, $keyPair, $allowUnsigned);
                $this->info("{$name} sağlam: imza, özetler, şifre çözme ve döküm tamam (".implode(', ', array_keys($manifest['parts'])).').');

                return self::SUCCESS;
            }

            $target = (string) ($this->option('database') ?: $database->databaseName());
            $live = $target === $database->databaseName();

            if ($live && ! $this->confirmLiveRestore($name, $target)) {
                $this->warn('Vazgeçildi; hiçbir şey değişmedi.');

                return self::FAILURE;
            }

            if ($live && ! $this->option('no-safety-backup')) {
                $this->line('Şu anki durumun güvenlik yedeği alınıyor…');
                $safety = $backups->create();
                $this->info("Güvenlik yedeği: {$safety['name']}");
            }

            $this->line("{$name} doğrulanıp {$target} veritabanına yükleniyor…");
            $result = $backups->restore($name, $keyPair, $target, withFiles: ! $this->option('no-files'), allowUnsigned: $allowUnsigned);
        } catch (BackupException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        Log::warning('BACKUP_RESTORED', ['name' => $name, 'database' => $target]);
        $this->info("Geri yüklendi: {$name} → {$target}");
        $this->compare($result['manifest']['database']['tables'] ?? [], $result['counts']);

        if ($result['previous_files'] !== null) {
            $this->line("Önceki kullanıcı dosyaları şuraya taşındı: {$result['previous_files']}");
        }
        if ($live) {
            $this->newLine();
            $this->line('Sonraki adımlar:');
            $this->line('  php artisan migrate --force   (yedek eski bir sürümden alındıysa)');
            $this->line('  php artisan queue:restart     (işçiler yeni veriyle başlasın)');
        } else {
            $this->line("Prova veritabanı {$target} inceleme için bırakıldı; işiniz bitince silebilirsiniz.");
        }

        return self::SUCCESS;
    }

    private function readKeyFile(): string
    {
        $path = (string) $this->option('key-file');
        if ($path === '') {
            throw new BackupException('--key-file ile gizli anahtar dosyasını verin.');
        }
        if (! is_file($path) || ! is_readable($path)) {
            throw new BackupException("Anahtar dosyası okunamadı: {$path}");
        }
        if (DIRECTORY_SEPARATOR === '/' && (fileperms($path) & 0o077) !== 0) {
            $this->warn("{$path} başka kullanıcılar tarafından okunabilir; izni 600 yapın.");
        }

        return trim((string) file_get_contents($path));
    }

    private function latest(BackupManager $backups): string
    {
        foreach ($backups->list() as $backup) {
            if ($backup['complete']) {
                return $backup['name'];
            }
        }

        throw new BackupException('Tamamlanmış yedek yok.');
    }

    private function confirmLiveRestore(string $name, string $database): bool
    {
        $this->warn("DİKKAT: canlı veritabanındaki ({$database}) bütün tablolar silinip yerine {$name} yazılacak.");
        $this->warn('Yedekten sonra yapılan bütün değişiklikler kaybolur.');

        if ($this->option('force')) {
            return true;
        }
        if (! $this->input->isInteractive()) {
            $this->error('Etkileşimsiz çalışmada canlı geri yükleme için --force gerekir.');

            return false;
        }

        return $this->confirm('Devam edilsin mi?', false);
    }

    /**
     * @param  array<string, int>  $expected
     * @param  array<string, int>  $actual
     */
    private function compare(array $expected, array $actual): void
    {
        $rows = [];
        foreach (array_unique(array_merge(array_keys($expected), array_keys($actual))) as $table) {
            $before = $expected[$table] ?? null;
            $after = $actual[$table] ?? null;
            $rows[] = [$table, $before ?? '—', $after ?? '—', $before === $after ? 'aynı' : 'FARKLI'];
        }
        sort($rows);

        $this->table(['Tablo', 'Yedekte', 'Geri yüklenen', ''], $rows);
        $this->line('Yedekteki sayılar döküm başlamadan hemen önce alınır; o anda yazılan kayıtlar küçük farka yol açabilir.');
    }
}
