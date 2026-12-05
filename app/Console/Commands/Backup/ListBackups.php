<?php

namespace App\Console\Commands\Backup;

use App\Services\Backup\BackupManager;
use App\Services\Backup\Bytes;
use Illuminate\Console\Command;

class ListBackups extends Command
{
    protected $signature = 'finance:backup:list';

    protected $description = 'Diskteki yedekleri listeler';

    public function handle(BackupManager $backups): int
    {
        $list = $backups->list();
        if ($list === []) {
            // İzleme için: hiç yedek olmaması da bir hatadır.
            $this->error('Hiç yedek yok.');

            return self::FAILURE;
        }

        $this->table(['Ad', 'Alınma (UTC)', 'Boyut', 'Dosyalar', 'Durum'], array_map(fn (array $b) => [
            $b['name'],
            $b['created_at']->format('Y-m-d H:i:s'),
            Bytes::human($b['bytes']),
            $b['files'] ? 'var' : 'yok',
            $b['complete'] ? 'tamam' : 'YARIM',
        ], $list));

        $latest = collect($list)->firstWhere('complete', true);
        if ($latest === null) {
            $this->error('Tamamlanmış yedek yok.');

            return self::FAILURE;
        }

        $this->line('Son tam yedek '.$latest['created_at']->diffForHumans().' alındı.');

        return self::SUCCESS;
    }
}
