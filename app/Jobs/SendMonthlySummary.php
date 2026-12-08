<?php

namespace App\Jobs;

use App\Interface\ReportRepositoryInterface;
use App\Models\User;
use App\Notifications\MonthlySummaryNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tek kullanıcının bir aylık özetini hesaplayıp gönderir. Kullanıcı açıkça
 * verildiği için oturum (Auth) gerektirmez; komut satırı ve kuyrukta çalışır.
 *
 * Gönderim (kullanıcı, ay) başına bir kez: komut yeniden çalışsa ya da iş
 * yeniden denense de ikinci e-posta gitmez. Hak gönderimden önce benzersiz
 * satırla atomik olarak alınır; gönderim hata verirse geri bırakılır.
 */
class SendMonthlySummary implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public int $userId,
        public string $startDate,
        public string $endDate,
    ) {}

    public function handle(ReportRepositoryInterface $reports): void
    {
        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        $summary = $reports->getSummary($user->id, (string) $user->currency, 'custom', $this->startDate, $this->endDate);

        // Hiç hareket olmayan ay için e-posta gönderilmez.
        if ($summary['income']->isZero() && $summary['expense']->isZero()) {
            return;
        }

        $claim = ['user_id' => $user->id, 'month' => substr($this->startDate, 0, 7)];
        if (DB::table('monthly_summary_deliveries')->insertOrIgnore($claim + ['created_at' => now()]) === 0) {
            return;
        }

        try {
            $user->notify(new MonthlySummaryNotification(array_map(fn ($m) => $m->toDecimal(), $summary)));
        } catch (Throwable $e) {
            DB::table('monthly_summary_deliveries')->where($claim)->delete();

            throw $e;
        }
    }
}
