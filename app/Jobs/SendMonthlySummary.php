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

/**
 * Tek kullanıcının bir aylık özetini hesaplayıp gönderir. Kullanıcı açıkça
 * verildiği için oturum (Auth) gerektirmez; komut satırı ve kuyrukta çalışır.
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

        $user->notify(new MonthlySummaryNotification(array_map(fn ($m) => $m->toDecimal(), $summary)));
    }
}
