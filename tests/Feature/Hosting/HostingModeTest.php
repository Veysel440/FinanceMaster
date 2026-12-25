<?php

namespace Tests\Feature\Hosting;

use App\Jobs\SendPasswordResetLink;
use App\Models\Account;
use App\Models\User;
use App\Notifications\OpsAlertNotification;
use App\Services\Hosting\InlineEvent;
use App\Services\Hosting\InlineSchedule;
use App\Services\Ops\ScheduleMonitor;
use App\Support\Hsts;
use App\Support\ProcessSupport;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\PdfFactory;
use Tests\TestCase;

/** Paylaşımlı barındırma (ADR 0033): proc_open ve sürekli işçi olmadan da aynı sonuç. */
class HostingModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function withoutProcesses(): void
    {
        $this->app->instance(ProcessSupport::class, new class extends ProcessSupport
        {
            public function missing(): array
            {
                return ['proc_open'];
            }
        });
    }

    /** Zamanlamayı geçerli ayarlarla baştan kurar (routes/console.php yeniden okunur). */
    private function schedule(): Schedule
    {
        $this->app->forgetInstance(Schedule::class);
        ScheduleFacade::clearResolvedInstances();
        require base_path('routes/console.php');

        return $this->app->make(Schedule::class);
    }

    public function test_mode_is_chosen_from_config_and_server(): void
    {
        $this->assertNotInstanceOf(InlineSchedule::class, $this->schedule());

        config(['hosting.schedule_mode' => 'inline']);
        $this->assertInstanceOf(InlineSchedule::class, $this->schedule());

        config(['hosting.schedule_mode' => 'auto']);
        $this->withoutProcesses();
        $this->assertInstanceOf(InlineSchedule::class, $this->schedule());

        config(['hosting.schedule_mode' => 'process']);
        $this->assertNotInstanceOf(InlineSchedule::class, $this->schedule());
    }

    public function test_both_modes_have_identical_tasks_and_locks(): void
    {
        $shape = fn (Schedule $s) => array_map(fn (Event $e) => [$e->command, $e->expression, $e->mutexName(), $e->timezone, $e->withoutOverlapping, $e->expiresAt, $e->onOneServer], $s->events());
        $process = $shape($this->schedule());
        config(['hosting.schedule_mode' => 'inline']);

        $this->assertNotEmpty($process);
        $this->assertEquals($process, $shape($this->schedule()));
    }

    public function test_inline_task_runs_command_with_its_arguments(): void
    {
        config(['hosting.schedule_mode' => 'inline']);
        $seen = [];
        Artisan::command('test:gorev {ad} {--kez=}', function () use (&$seen) {
            $seen[] = [$this->argument('ad'), $this->option('kez')];
        });

        $event = $this->schedule()->command('test:gorev', ['iki kelime', '--kez=3']);
        $event->run($this->app);

        $this->assertInstanceOf(InlineEvent::class, $event);
        $this->assertSame(0, $event->exitCode);
        $this->assertSame([['iki kelime', '3']], $seen);
    }

    public function test_inline_failure_is_reported_releases_lock_and_next_task_still_runs(): void
    {
        Notification::fake();
        config(['hosting.schedule_mode' => 'inline', 'ops.alert_email' => 'ops@example.test']);
        $order = [];
        Artisan::command('test:patlar', function () {
            throw new RuntimeException('olmadı');
        });
        Artisan::command('test:uzun', function () use (&$order) {
            $order[] = 'uzun';
        });
        Artisan::command('test:kisa', function () use (&$order) {
            $order[] = 'kisa';
        });

        $this->app->forgetInstance(Schedule::class);
        $schedule = $this->app->make(Schedule::class);
        $failing = $schedule->command('test:patlar')->everyMinute()->withoutOverlapping(5);
        $schedule->command('test:uzun')->everyMinute()->runInBackground();
        $schedule->command('test:kisa')->everyMinute();
        $this->assertNull($this->app->make(ScheduleMonitor::class)->lastSuccess($schedule));

        $this->app->make(Kernel::class)->call('schedule:run');

        // Uzun görev sona alındı; patlayan görev ötekileri durdurmadı.
        $this->assertSame(['kisa', 'uzun'], $order);
        $this->assertFalse($failing->mutex->exists($failing));
        Notification::assertSentOnDemand(OpsAlertNotification::class);
        $this->assertNotNull($this->app->make(ScheduleMonitor::class)->lastSuccess($schedule));
    }

    public function test_inline_nonzero_exit_counts_as_failure(): void
    {
        Notification::fake();
        config(['hosting.schedule_mode' => 'inline', 'ops.alert_email' => 'ops@example.test']);
        Artisan::command('test:olmadi', fn () => 3);
        $this->app->forgetInstance(Schedule::class);
        $schedule = $this->app->make(Schedule::class);
        $event = $schedule->command('test:olmadi')->everyMinute();

        $this->app->make(Kernel::class)->call('schedule:run');

        $this->assertSame(3, $event->exitCode);
        $this->assertNull($this->app->make(ScheduleMonitor::class)->lastSuccess($schedule));
        Notification::assertSentOnDemand(OpsAlertNotification::class);
    }

    public function test_shell_command_is_refused_not_skipped(): void
    {
        config(['hosting.schedule_mode' => 'inline']);
        $this->expectException(\LogicException::class);
        $this->schedule()->exec('rm -rf x')->run($this->app);
    }

    public function test_five_minute_cron_misses_nothing(): void
    {
        config(['backup.enabled' => true, 'hosting.drain_queue' => true, 'stocks.enabled' => true]);
        foreach ($this->schedule()->events() as $event) {
            $minute = explode(' ', $event->expression)[0];
            $ok = $minute === '*' || preg_match('/^(\*\/\d*[05]|\d*[05])$/', $minute) === 1;
            $this->assertTrue($ok, "{$event->command}: {$event->expression} beş dakikalık cron'da kaçar.");
        }
    }

    public function test_queue_is_drained_by_schedule_only_when_enabled(): void
    {
        $find = fn () => array_values(array_filter($this->schedule()->events(), fn (Event $e) => str_contains((string) $e->command, 'queue:work')));
        $this->assertSame([], $find());

        config(['hosting.drain_queue' => true, 'hosting.schedule_mode' => 'inline', 'queue.default' => 'database']);
        Notification::fake();
        $user = User::factory()->create();
        SendPasswordResetLink::dispatch($user->email);
        $this->assertSame(1, DB::table('jobs')->count());

        [$event] = $find();
        $this->assertTrue($event->deferred);
        $event->run($this->app);

        $this->assertSame(0, $event->exitCode);
        $this->assertSame(0, DB::table('jobs')->count() + DB::table('failed_jobs')->count());
    }

    public function test_pdf_without_processes_gets_clear_message(): void
    {
        $this->withoutProcesses();
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);
        $pdf = PdfFactory::statement([[40 => 'Tarih', 120 => 'Aciklama', 400 => 'Tutar'], [40 => '01.03.2026', 120 => 'A', 395 => '1,00']]);

        $this->actingAs($user)->post('/import/onizleme', ['account_id' => $account->id, 'file' => UploadedFile::fake()->createWithContent('e.pdf', $pdf)])
            ->assertSessionHasErrorsIn('upload', ['file' => 'Bu sunucuda PDF okunamıyor. Bankanızın CSV ya da Excel (.xlsx) ekstresini yükleyin.']);
        $this->actingAs($user)->get('/import')->assertOk()->assertSee(__('web.import.noPdf'));
    }

    public function test_real_php_without_proc_open_fails_cleanly(): void
    {
        $code = 'require "vendor/autoload.php"; echo json_encode((new App\Support\ProcessSupport)->missing());'
            .'try { App\Services\Backup\StreamingProcess::run(["x"]); } catch (App\Services\Backup\Exceptions\BackupException $e) { echo "|", $e->getMessage(); }';
        $process = new Process([PHP_BINARY, '-d', 'disable_functions=proc_open', '-r', $code], base_path());
        $process->mustRun();

        $this->assertSame('["proc_open"]|Bu sunucuda komut çalıştırılamıyor (proc_open kapalı). Yedeği barındırma panelinden alın.', $process->getOutput());
    }

    // --- Alt dizin ve sembolik bağsız sunucu ---

    public function test_photo_is_served_without_symlink_and_path_is_locked(): void
    {
        Storage::fake('public');
        $name = str_repeat('a', 40).'.png';
        Storage::disk('public')->put('profile-photos/'.$name, 'png');
        Storage::disk('public')->put('profile-photos/not.txt', 'gizli');

        $response = $this->get('/storage/profile-photos/'.$name)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame([], $response->headers->getCookies());
        foreach (['not.txt', str_repeat('b', 40).'.png', '..%2F..%2F.env', $name.'.php'] as $bad) {
            $this->get('/storage/profile-photos/'.$bad)->assertNotFound();
        }
    }

    public function test_hsts_does_not_bind_sibling_subdomains_from_a_subdirectory(): void
    {
        $root = Request::create('https://ornek.test/login');
        $sub = Request::create('https://ornek.test/finans/login', server: ['SCRIPT_NAME' => '/finans/index.php', 'SCRIPT_FILENAME' => '/x/finans/index.php']);

        $this->assertSame('max-age=31536000; includeSubDomains', Hsts::value($root));
        $this->assertSame('max-age=31536000', Hsts::value($sub));
    }
}
