<?php

namespace App\Console\Commands\Ops;

use App\Domain\Calendar\TurkishHolidays;
use App\Services\Backup\BackupFreshness;
use App\Services\Ops\OpsAlerter;
use App\Services\Ops\ScheduleMonitor;
use App\Support\BusinessDate;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Tek komutla işletim sağlığı: gecikmiş zamanlanmış görevler, başarısız
 * kuyruk işleri, takılmış bütçe uyarıları, yedek tazeliği, e-posta ayarı. Sorun varsa
 * sıfırdan farklı çıkış kodu döner; dış izleme (sunucudaki cron, uptime
 * servisi) bu kodu izler. Zamanlayıcı da saatte bir --alert ile çalıştırır.
 */
class CheckOperations extends Command
{
    protected $signature = 'finance:ops:check {--alert : Sorun varsa yöneticiye e-posta gönder}';

    protected $description = 'Zamanlanmış görevleri, kuyruğu, bütçe uyarılarını ve yedeği denetler';

    public function handle(Schedule $schedule, ScheduleMonitor $monitor, BackupFreshness $backups, OpsAlerter $alerter): int
    {
        $problems = [];

        foreach ($monitor->late($schedule) as $late) {
            // Çalışan denetim gecikmiş değildir. Sorun bulunca başarısız biter; kendini sayarsa bir daha düzelmez.
            if (str_starts_with($late['task'], (string) $this->getName())) {
                continue;
            }
            $problems[] = "Gecikmiş görev: {$late['task']} (beklenen: {$late['due']->format('Y-m-d H:i')}, son başarı: "
                .($late['last']?->format('Y-m-d H:i') ?? 'hiç').')';
        }

        $failedJobs = DB::table((string) config('queue.failed.table', 'failed_jobs'))->where('failed_at', '>=', now()->subDay())->count();
        if ($failedJobs > 0) {
            $problems[] = "failed_jobs: son 24 saatte {$failedJobs} başarısız kuyruk işi.";
        }

        $stuck = DB::table('budget_alerts')
            ->whereIn('status', ['pending', 'sending'])
            ->where('created_at', '<', now()->subMinutes(max(1, (int) config('ops.stuck_alert_minutes', 30))))
            ->count();
        $failedAlerts = DB::table('budget_alerts')->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count();
        if ($stuck > 0 || $failedAlerts > 0) {
            $problems[] = "budget_alerts: {$stuck} takılmış, son 7 günde {$failedAlerts} gönderilemeyen uyarı.";
        }

        if (config('backup.enabled') && ($backup = $backups->problem()) !== null) {
            $problems[] = 'Yedek: '.$backup;
        }

        if (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true)) {
            $problems[] = 'E-posta gönderilmiyor (MAIL_MAILER='.config('mail.default').'): şifre sıfırlama, e-posta onayı ve uyarılar kullanıcıya ulaşmaz.';
        }

        // Çalışan bir şey bozuk değildir: çıkış kodunu değiştirmez, e-postası ayda birdir.
        if (($holidays = TurkishHolidays::warning(BusinessDate::today())) !== null) {
            $this->warn($holidays);
            if ($this->option('alert') && Cache::add('ops:holidays:'.BusinessDate::today()->format('Y-m'), true, now()->addDays(32))) {
                $alerter->alert('HOLIDAY_TABLE_ENDING', 'ops:holidays', 'Bayram takvimi yenilenmeli', [$holidays]);
            }
        }

        if ($problems === []) {
            $this->info('Her şey yolunda.');

            return self::SUCCESS;
        }

        foreach ($problems as $problem) {
            $this->error($problem);
        }

        if ($this->option('alert')) {
            $alerter->alert('OPS_CHECK_FAILED', 'ops:check', 'İşletim denetimi: '.count($problems).' sorun', $problems, ['problems' => count($problems)]);
        }

        return self::FAILURE;
    }
}
