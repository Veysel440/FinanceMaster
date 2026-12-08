<?php

namespace App\Services\Backup;

/**
 * Son tam yedeğin tazeliği. Yedek komutu hata verirse ayrıca uyarı gönderir;
 * bu denetim komutun hiç çalışmadığı durumu da yakalar (zamanlayıcı durdu,
 * yedek açık sanılıyor ama kapalı, disk dolu ve klasör yarım kalıyor).
 */
final class BackupFreshness
{
    public function __construct(private BackupManager $backups) {}

    /** Sorun yoksa null, varsa tek satırlık açıklama. */
    public function problem(): ?string
    {
        $latest = null;
        foreach ($this->backups->list() as $backup) {
            if ($backup['complete'] && $backup['bytes'] > 0) {
                $latest = $backup;
                break;
            }
        }

        if ($latest === null) {
            return 'Tamamlanmış yedek yok.';
        }

        $limit = max(1, (int) config('backup.max_age_hours', 26));
        $hours = (int) floor((now()->getTimestamp() - $latest['created_at']->getTimestamp()) / 3600);
        if ($hours > $limit) {
            return "Son tam yedek {$hours} saat önce alındı (sınır {$limit} saat): {$latest['name']}.";
        }

        return null;
    }
}
