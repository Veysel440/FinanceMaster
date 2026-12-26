<?php

namespace Tests\Feature\Console;

use App\Interface\ReportRepositoryInterface;
use App\Jobs\SendMonthlySummary;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\MonthlySummaryNotification;
use App\Notifications\OpsAlertNotification;
use App\Services\Ops\OpsAlerter;
use Carbon\CarbonInterval;
use Cron\CronExpression;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Otomasyon denetiminin bulguları (Paket 4): zamanlanmış görevler, kuyruk,
 * yedek denetimi, aylık özet, saklama süreleri.
 */
class OperationsTest extends TestCase
{
    use RefreshDatabase;

    private const ALERT_TO = 'ops@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['ops.alert_email' => self::ALERT_TO]);
    }

    private function scheduled(string $needle): Event
    {
        foreach (app(Schedule::class)->events() as $event) {
            // Tam komut adı: "finance:prune", "finance:prune-demo-users" ile karışmasın.
            if (preg_match('/'.preg_quote($needle, '/').'(\s|$)/', (string) $event->command) === 1) {
                $this->addToAssertionCount(1);

                return $event;
            }
        }

        $this->fail("Zamanlamada yok: {$needle}");
    }

    /** @return list<OpsAlertNotification> */
    private function alerts(): array
    {
        $sent = [];
        Notification::assertSentOnDemand(OpsAlertNotification::class, function (OpsAlertNotification $n, array $channels, AnonymousNotifiable $to) use (&$sent) {
            if (($to->routes['mail'] ?? null) === self::ALERT_TO) {
                $sent[] = $n;
            }

            return true;
        });

        return $sent;
    }

    /** @return list<OpsAlertNotification> */
    private function holidayAlerts(): array
    {
        return array_values(array_filter($this->alerts(), fn (OpsAlertNotification $n) => $n->subject === 'Bayram takvimi yenilenmeli'));
    }

    private function captureErrorLog(): string
    {
        $path = storage_path('logs/test-ops-'.getmypid().'.log');
        @unlink($path);
        config(['logging.channels.error_log' => ['driver' => 'single', 'path' => $path, 'level' => 'debug']]);
        Log::forgetChannel('error_log');

        return $path;
    }

    // --- O1: zamanlanmış görev hatası haber verir ---

    public function test_failed_scheduled_task_is_logged_and_alerted_once_per_hour(): void
    {
        $log = $this->captureErrorLog();
        $event = $this->scheduled('finance:generate-recurring');

        event(new ScheduledTaskFailed($event, new RuntimeException('veritabanı yok')));
        $this->assertCount(1, $this->alerts(), 'İstisna tek başına da haber verir.');
        $event->exitCode = 1;
        event(new ScheduledTaskFinished($event, 0.5));

        $alerts = $this->alerts();
        $this->assertCount(1, $alerts, 'Aynı görev için saatte tek uyarı.');
        $this->assertStringContainsString('finance:generate-recurring', $alerts[0]->subject);
        $this->assertStringContainsString('SCHEDULED_TASK_FAILED', (string) file_get_contents($log));

        // Bir saat sonra yeniden haber verilir.
        $this->travel(61)->minutes();
        event(new ScheduledTaskFinished($event, 0.5));
        $this->assertCount(2, $this->alerts());
    }

    public function test_nonzero_exit_without_exception_is_also_a_failure(): void
    {
        $event = $this->scheduled('finance:post-installments');
        $event->exitCode = 1;

        event(new ScheduledTaskFinished($event, 0.2));

        $this->assertCount(1, $this->alerts());
    }

    public function test_ops_check_reports_tasks_that_stopped_running(): void
    {
        foreach (app(Schedule::class)->events() as $event) {
            $event->exitCode = 0;
            event(new ScheduledTaskFinished($event, 0.1));
        }
        $this->artisan('finance:ops:check')->assertSuccessful();

        // İki gün hiçbir görev çalışmadı: her dakikalık uyarı teslimi de günlük görev de gecikmiş.
        $this->travel(2)->days();
        $this->artisan('finance:ops:check')
            ->expectsOutputToContain('finance:deliver-budget-alerts')
            ->expectsOutputToContain('finance:generate-recurring')
            ->assertFailed();
    }

    public function test_ops_check_warns_once_a_month_before_the_holiday_table_ends(): void
    {
        $this->travelTo('2029-12-31 12:00:00');
        $this->artisan('finance:ops:check', ['--alert' => true])->doesntExpectOutputToContain('bayram takvimi')->assertSuccessful();

        $this->travelTo('2030-01-01 12:00:00');
        Cache::flush();
        // Uyarı çıkış kodunu bozmaz: dış izleme bir yıl boyunca arıza göstermesin.
        $this->artisan('finance:ops:check', ['--alert' => true])->expectsOutputToContain('Dinî bayram takvimi 2030')->assertSuccessful();
        $this->travel(2)->hours();
        $this->artisan('finance:ops:check', ['--alert' => true]);
        $this->assertCount(1, $this->holidayAlerts());

        $this->travelTo('2030-02-01 12:00:00');
        $this->artisan('finance:ops:check', ['--alert' => true]);
        $this->assertCount(2, $this->holidayAlerts());
    }

    public function test_ops_check_reports_mail_that_is_only_logged_in_production(): void
    {
        foreach (app(Schedule::class)->events() as $event) {
            $event->exitCode = 0;
            event(new ScheduledTaskFinished($event, 0.1));
        }
        config(['mail.default' => 'log']);
        $this->artisan('finance:ops:check')->assertSuccessful();

        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('finance:ops:check')->expectsOutputToContain('MAIL_MAILER=log')->assertFailed();
        config(['mail.default' => 'smtp']);
        $this->artisan('finance:ops:check')->assertSuccessful();
    }

    /** Denetim sorun bulunca başarısız biter; kendini gecikmiş sayarsa sorun çözülse de hep başarısız kalırdı. */
    public function test_ops_check_recovers_once_the_problem_is_solved(): void
    {
        $finish = function (int $check): void {
            foreach (app(Schedule::class)->events() as $event) {
                $event->exitCode = str_contains((string) $event->command, 'finance:ops:check') ? $check : 0;
                event(new ScheduledTaskFinished($event, 0.1));
            }
        };
        $finish(0);
        $this->app->detectEnvironment(fn () => 'production');
        config(['mail.default' => 'log']);

        $this->travel(2)->hours();
        $finish(1);
        $this->artisan('finance:ops:check')
            ->expectsOutputToContain('MAIL_MAILER=log')
            ->doesntExpectOutputToContain('Gecikmiş görev')
            ->assertFailed();

        config(['mail.default' => 'smtp']);
        $this->artisan('finance:ops:check')->assertSuccessful();
    }

    public function test_successful_runs_clear_lateness_within_the_grace_period(): void
    {
        $this->artisan('finance:ops:check')->assertSuccessful();
        $this->travel(2)->days();
        $this->artisan('finance:ops:check')->assertFailed();

        foreach (app(Schedule::class)->events() as $event) {
            $event->exitCode = 0;
            event(new ScheduledTaskFinished($event, 0.1));
        }
        $this->artisan('finance:ops:check')->assertSuccessful();

        // Her dakikalık görev 10 dakikadır çalışmadı: bekleme payı (15) içinde.
        $this->travel(10)->minutes();
        $this->artisan('finance:ops:check')->assertSuccessful();

        $this->travel(15)->minutes();
        $this->artisan('finance:ops:check')
            ->expectsOutputToContain('finance:deliver-budget-alerts')
            ->assertFailed();
    }

    public function test_alerts_are_throttled_per_topic_not_globally(): void
    {
        $alerter = app(OpsAlerter::class);
        $alerter->alert('X', 'task:a', 'a bozuldu', []);
        $alerter->alert('X', 'task:a', 'a bozuldu', []);
        $alerter->alert('X', 'task:b', 'b bozuldu', []);

        $this->assertSame(['a bozuldu', 'b bozuldu'], array_map(fn (OpsAlertNotification $n) => $n->subject, $this->alerts()));
    }

    public function test_fresh_install_is_not_reported_until_a_run_is_actually_missed(): void
    {
        // Hiç çalıştırma kaydı yok (yeni kurulum ya da önbellek silindi).
        $this->artisan('finance:ops:check')->assertSuccessful();

        $this->travel(20)->minutes();
        $this->artisan('finance:ops:check')
            ->expectsOutputToContain('finance:deliver-budget-alerts')
            ->doesntExpectOutputToContain('finance:send-monthly-summaries')
            ->assertFailed();
    }

    public function test_ops_check_alerts_on_failed_jobs_and_stuck_budget_alerts(): void
    {
        foreach (app(Schedule::class)->events() as $event) {
            $event->exitCode = 0;
            event(new ScheduledTaskFinished($event, 0.1));
        }
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default',
            'payload' => '{}', 'exception' => 'x', 'failed_at' => now(),
        ]);

        $this->artisan('finance:ops:check', ['--alert' => true])
            ->expectsOutputToContain('failed_jobs')
            ->assertFailed();
        $this->assertCount(1, $this->alerts());
    }

    // --- O2: kilitler sonsuza dek kalmaz ---

    public function test_overlap_locks_expire_soon_after_the_next_run(): void
    {
        foreach (app(Schedule::class)->events() as $event) {
            if (! $event->withoutOverlapping) {
                continue;
            }

            $cron = new CronExpression($event->expression);
            $next = $cron->getNextRunDate('2027-01-05 12:00:00');
            $after = $cron->getNextRunDate($next);
            $interval = (int) (($after->getTimestamp() - $next->getTimestamp()) / 60);

            $this->assertLessThan(1440, $event->expiresAt, "{$event->command}: çöken bir çalıştırma görevi 24 saat kilitlememeli.");
            $this->assertLessThanOrEqual(max($interval, 15), $event->expiresAt, "{$event->command}: kilit bir sonraki çalıştırmadan sonra da sürüyor.");
        }
    }

    // --- O3: yedek tazeliği ---

    private function backupAt(string $ago, bool $complete = true): void
    {
        $name = 'fm-'.now('UTC')->sub(CarbonInterval::fromString($ago))->format('Ymd-His');
        Storage::disk('backups')->put("{$name}/database.sql.gz.fmbk", str_repeat('x', 100));
        if ($complete) {
            Storage::disk('backups')->put("{$name}/manifest.json", '{}');
        }
    }

    public function test_backup_check_fails_when_there_is_no_recent_complete_backup(): void
    {
        Storage::fake('backups');
        config(['backup.disk' => 'backups']);

        $this->artisan('finance:backup:check')->assertFailed();

        $this->backupAt('30 hours');
        $this->backupAt('1 hour', complete: false);
        $this->artisan('finance:backup:check', ['--alert' => true])->expectsOutputToContain('30')->assertFailed();
        $this->assertCount(1, $this->alerts());

        $this->backupAt('2 hours');
        $this->artisan('finance:backup:check')->assertSuccessful();
    }

    public function test_backup_check_is_scheduled_when_backups_are_enabled(): void
    {
        config(['backup.enabled' => true]);
        // routes/console.php yapılandırmayı yüklenirken okur: açıkken yeniden yükle.
        require base_path('routes/console.php');

        $this->scheduled('finance:backup:check');
    }

    // --- O4: aylık özet bir kez gider ---

    public function test_monthly_summary_is_sent_once_per_user_and_month(): void
    {
        $user = User::factory()->create();
        Transaction::factory()->create([
            'user_id' => $user->id, 'type' => 'expense',
            'category_id' => Category::factory()->create(['user_id' => $user->id])->id,
            'amount' => 50, 'date' => '2026-11-10',
        ]);

        // Komut iki kez çalıştı (elle yeniden çalıştırma, ya da iş yeniden denendi).
        $this->artisan('finance:send-monthly-summaries', ['--month' => '2026-11'])->assertSuccessful();
        $this->artisan('finance:send-monthly-summaries', ['--month' => '2026-11'])->assertSuccessful();
        (new SendMonthlySummary($user->id, '2026-11-01', '2026-11-30'))->handle(app(ReportRepositoryInterface::class));

        Notification::assertSentToTimes($user, MonthlySummaryNotification::class, 1);
        $this->assertSame(1, DB::table('monthly_summary_deliveries')->where('user_id', $user->id)->count());
    }

    public function test_failed_send_releases_the_month_so_a_retry_can_send(): void
    {
        $user = User::factory()->create();
        Transaction::factory()->create([
            'user_id' => $user->id, 'type' => 'expense',
            'category_id' => Category::factory()->create(['user_id' => $user->id])->id,
            'amount' => 50, 'date' => '2026-11-10',
        ]);
        Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('posta sunucusu yok'));

        try {
            (new SendMonthlySummary($user->id, '2026-11-01', '2026-11-30'))->handle(app(ReportRepositoryInterface::class));
            $this->fail('Hata yukarı iletilmeli (iş yeniden denensin).');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, DB::table('monthly_summary_deliveries')->count());
    }

    // --- O5: saklama süreleri ---

    public function test_prune_removes_old_notifications_and_ledger_rows(): void
    {
        $user = User::factory()->create();
        $note = fn (string $age, ?string $readAgo) => DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => 'x', 'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id,
            'data' => '{}', 'read_at' => $readAgo === null ? null : now()->sub(CarbonInterval::fromString($readAgo)),
            'created_at' => now()->sub(CarbonInterval::fromString($age)), 'updated_at' => now(),
        ]);
        $note('200 days', '190 days');   // okunmuş, eski: silinir
        $note('100 days', '90 days');    // okunmuş, yeni: kalır
        $note('400 days', null);         // okunmamış, çok eski: silinir
        $note('200 days', null);         // okunmamış: kalır
        DB::table('monthly_summary_deliveries')->insert([
            ['user_id' => $user->id, 'month' => '2023-01', 'created_at' => now()->subMonths(30)],
            ['user_id' => $user->id, 'month' => '2026-10', 'created_at' => now()->subMonth()],
        ]);

        $this->artisan('finance:prune')->assertSuccessful();

        $this->assertSame(2, DB::table('notifications')->count());
        $this->assertSame(['2026-10'], DB::table('monthly_summary_deliveries')->pluck('month')->all());
        $this->scheduled('finance:prune');
        $this->scheduled('auth:clear-resets');
    }

    // --- O6: kuyruk hatası haber verir, kişisel veri yazmaz ---

    public function test_failed_job_is_logged_without_its_message_and_alerted(): void
    {
        $log = $this->captureErrorLog();
        $job = Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\\Jobs\\SendMonthlySummary');
        $job->shouldReceive('getQueue')->andReturn('default');
        $job->shouldReceive('uuid')->andReturn('iş-1');
        $job->shouldReceive('getConnectionName')->andReturn('database');

        event(new JobFailed('database', $job, new RuntimeException('ayse@example.test adresine gönderilemedi')));
        event(new JobFailed('database', $job, new RuntimeException('ayse@example.test adresine gönderilemedi')));

        $written = (string) file_get_contents($log);
        $this->assertStringContainsString('JOB_FAILED', $written);
        $this->assertStringContainsString('SendMonthlySummary', $written);
        $this->assertStringNotContainsString('ayse@example.test', $written);
        $alerts = $this->alerts();
        $this->assertCount(1, $alerts, 'Aynı iş türü için saatte tek uyarı.');
        $this->assertStringNotContainsString('ayse@example.test', json_encode($alerts[0]->toMail(new AnonymousNotifiable)->toArray()) ?: '');
    }
}
