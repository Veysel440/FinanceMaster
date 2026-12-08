<?php

namespace App\Console\Commands\Backup;

use App\Services\Backup\BackupFreshness;
use App\Services\Ops\OpsAlerter;
use Illuminate\Console\Command;

class CheckBackups extends Command
{
    protected $signature = 'finance:backup:check {--alert : Sorun varsa yöneticiye e-posta gönder}';

    protected $description = 'Son tam yedeğin yeterince yeni olduğunu denetler (izleme için çıkış kodu)';

    public function handle(BackupFreshness $freshness, OpsAlerter $alerter): int
    {
        $problem = $freshness->problem();
        if ($problem === null) {
            $this->info('Son tam yedek yeterince yeni.');

            return self::SUCCESS;
        }

        $this->error($problem);
        if ($this->option('alert')) {
            $alerter->alert('BACKUP_STALE', 'backup:stale', 'Yedek eskidi', [$problem]);
        }

        return self::FAILURE;
    }
}
