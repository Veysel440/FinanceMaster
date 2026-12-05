<?php

namespace App\Console\Commands;

use App\Actions\Users\DeleteAccount;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bekleme süresi dolan hesapları siler. Her hesap kendi veritabanı işleminde
 * silinir; biri hata verirse günlüğe yazılır ve diğerleri silinmeye devam
 * eder (bir sonraki çalıştırmada yeniden denenir).
 */
class DeleteScheduledAccounts extends Command
{
    protected $signature = 'finance:delete-scheduled-accounts';

    protected $description = 'Silme bekleme süresi dolan hesapları bütün verileriyle siler';

    public function handle(DeleteAccount $delete): int
    {
        $deleted = 0;
        $failed = 0;

        User::query()
            ->where('is_demo', false)
            ->whereNotNull('deletion_scheduled_at')
            ->where('deletion_scheduled_at', '<=', now())
            ->chunkById(50, function ($users) use ($delete, &$deleted, &$failed) {
                foreach ($users as $user) {
                    try {
                        $delete->eraseIfDue($user) && $deleted++;
                    } catch (Throwable $e) {
                        $failed++;
                        Log::channel('error_log')->error('ACCOUNT_DELETION_FAILED', [
                            'user_id' => $user->id,
                            'exception' => $e::class,
                            'message' => $e->getMessage(),
                        ]);
                    }
                }
            });

        $this->info("{$deleted} hesap silindi.".($failed > 0 ? " {$failed} hesap silinemedi (error_log)." : ''));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
