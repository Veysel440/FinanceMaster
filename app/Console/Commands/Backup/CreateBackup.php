<?php

namespace App\Console\Commands\Backup;

use App\Notifications\BackupFailedNotification;
use App\Services\Backup\BackupManager;
use App\Services\Backup\Bytes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Şifreli yedek alır, ardından saklama süresi dolan yedekleri siler.
 * Yedek alınamazsa eski yedeklere dokunulmaz.
 */
class CreateBackup extends Command
{
    protected $signature = 'finance:backup
        {--no-prune : Eski yedekleri silme}';

    protected $description = 'Veritabanı ve kullanıcı dosyalarının şifreli yedeğini alır';

    public function handle(BackupManager $backups): int
    {
        $started = microtime(true);

        try {
            $manifest = $backups->create();
        } catch (Throwable $e) {
            $this->report($e);
            $this->error('Yedek alınamadı: '.$e->getMessage());

            return self::FAILURE;
        }

        $bytes = array_sum(array_column($manifest['parts'], 'bytes'));
        $seconds = round(microtime(true) - $started, 1);
        Log::info('BACKUP_CREATED', ['name' => $manifest['name'], 'bytes' => $bytes, 'seconds' => $seconds]);
        $this->info("Yedek alındı: {$manifest['name']} (".Bytes::human($bytes).", {$seconds} sn).");

        if (! $this->option('no-prune')) {
            try {
                $deleted = $backups->prune();
                if ($deleted !== []) {
                    $this->line('Saklama süresi dolan yedekler silindi: '.implode(', ', $deleted));
                }
            } catch (Throwable $e) {
                // Yedek alındı; yalnızca temizlik başarısız. Bir sonraki çalıştırmada yeniden denenir.
                $this->report($e);
                $this->warn('Eski yedekler silinemedi: '.$e->getMessage());

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    private function report(Throwable $e): void
    {
        Log::channel('error_log')->error('BACKUP_FAILED', [
            'exception' => $e::class,
            'message' => $e->getMessage(),
        ]);

        $to = (string) config('backup.alert_email');
        if ($to === '') {
            return;
        }

        try {
            Notification::route('mail', $to)->notifyNow(new BackupFailedNotification($e->getMessage()));
        } catch (Throwable $mailError) {
            Log::channel('error_log')->error('BACKUP_ALERT_FAILED', ['message' => $mailError->getMessage()]);
        }
    }
}
