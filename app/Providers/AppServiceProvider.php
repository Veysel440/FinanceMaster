<?php

namespace App\Providers;

use App\Jobs\SendPushNotification;
use App\Models\User;
use App\Services\Backup\Contracts\DatabaseBackupDriver;
use App\Services\Backup\Contracts\FileArchiver;
use App\Services\Backup\MysqlBackupDriver;
use App\Services\Backup\TarFileArchiver;
use App\Services\Hosting\InlineSchedule;
use App\Services\Import\Isolation\ImportTempFiles;
use App\Services\Import\Isolation\IsolatedPhp;
use App\Services\Import\Isolation\ParseSlots;
use App\Services\Import\Pdf\PdfGuard;
use App\Services\Import\Pdf\SandboxedPdfExtractor;
use App\Services\Ops\OpsAlerter;
use App\Services\Ops\ScheduleMonitor;
use App\Support\ProcessSupport;
use App\Support\SharedReads;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\NotPwnedVerifier;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Telescope yalnızca geliştirme bağımlılığıdır; canlıda (composer install --no-dev)
        // sınıfları bulunmaz, bu yüzden yalnızca yerelde ve paket kuruluysa yüklenir.
        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }

        // proc_open kapalı sunucuda görevler bu süreçte çalışır (ADR 0033).
        $this->app->singleton(Schedule::class, function ($app) {
            $mode = config('hosting.schedule_mode');
            $inline = $mode === 'inline' || ($mode !== 'process' && ! $app->make(ProcessSupport::class)->available());

            return $inline
                ? (new InlineSchedule(config('app.schedule_timezone', config('app.timezone'))))->useCache(config('cache.schedule_store'))
                : $app->make(ConsoleKernel::class)->resolveConsoleSchedule();
        });

        // Bir istekte ya da kuyruk işinde tek örnek (ADR 0065).
        $this->app->scoped(SharedReads::class);

        // Yedekleme araçları (testlerde sahteleriyle değiştirilir).
        $this->app->bind(DatabaseBackupDriver::class, MysqlBackupDriver::class);
        $this->app->bind(FileArchiver::class, TarFileArchiver::class);

        // Ekstre ayrıştırma: yalıtım, eşzamanlılık ve geçici dosyalar (ADR 0031).
        $this->app->bind(ParseSlots::class, fn () => new ParseSlots(
            (string) config('imports.slot_directory'),
            (int) config('imports.parse_concurrency'),
            (float) config('imports.parse_wait_seconds'),
        ));
        $this->app->bind(IsolatedPhp::class, fn ($app) => new IsolatedPhp(
            config('imports.pdf_worker.php_binary') ?: null,
            $app->make(ImportTempFiles::class),
            $app->make(ProcessSupport::class),
        ));
        $this->app->bind(SandboxedPdfExtractor::class, fn ($app) => new SandboxedPdfExtractor(
            $app->make(PdfGuard::class),
            $app->make(IsolatedPhp::class),
            (string) config('imports.pdf_worker.script'),
            (string) config('imports.pdf_worker.memory_limit'),
            (float) config('imports.pdf_worker.timeout_seconds'),
            (int) config('imports.pdf_worker.max_output_bytes'),
        ));
        $this->app->bind(ImportTempFiles::class, fn () => new ImportTempFiles((string) config('imports.temp_directory')));

        // Sızıntı denetimi kısa sürede yanıt alamazsa vazgeçer (varsayılan 30 sn
        // kayıt formunu kilitlerdi); o durumda parola kabul edilir. Laravel'in
        // doğrulama sağlayıcısı ertelenmiş yüklendiği için singleton kaydı
        // sonradan ezilirdi; extend kalıcıdır.
        $this->app->extend(UncompromisedVerifier::class, fn ($verifier, $app) => new NotPwnedVerifier(
            $app->make(HttpFactory::class),
            (int) config('auth.password_policy.breach_timeout', 3),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->configureSlowQueryLogging();
        $this->configurePasswordPolicy();
        $this->configureOperationsMonitoring();
        $this->configurePushNotifications();
    }

    /** Uygulama içi her yeni bildirim, isteyen telefonlara da haber verilir (ADR 0083). */
    protected function configurePushNotifications(): void
    {
        Event::listen(NotificationSent::class, function (NotificationSent $e) {
            if ($e->notifiable instanceof User && $e->response instanceof DatabaseNotification) {
                SendPushNotification::announce($e->notifiable, $e->response);
            }
        });
    }

    /**
     * Zamanlanmış görev ve kuyruk hataları sessiz kalmasın (ADR 0023):
     * error_log günlüğüne yazılır, yöneticiye saatte bir e-posta gider.
     * Başarılı görevler finance:ops:check için "son başarı" bırakır.
     */
    protected function configureOperationsMonitoring(): void
    {
        Event::listen(ScheduledTaskFailed::class, fn (ScheduledTaskFailed $e) => app(ScheduleMonitor::class)->failed($e->task, $e->exception));
        Event::listen(ScheduledTaskFinished::class, fn (ScheduledTaskFinished $e) => app(ScheduleMonitor::class)->finished($e->task));
        Event::listen(ScheduledBackgroundTaskFinished::class, fn (ScheduledBackgroundTaskFinished $e) => app(ScheduleMonitor::class)->finished($e->task));

        // Hata iletisi yazılmaz: SMTP hatası gibi iletiler alıcı adresini taşır.
        Event::listen(JobFailed::class, function (JobFailed $e) {
            $job = $e->job->resolveName();
            app(OpsAlerter::class)->alert(
                'JOB_FAILED',
                'job:'.$job,
                "Kuyruk işi başarısız: {$job}",
                ["İş: {$job}", 'Kuyruk: '.$e->job->getQueue(), 'Hata türü: '.$e->exception::class],
                ['job' => $job, 'queue' => $e->job->getQueue(), 'connection' => $e->connectionName, 'uuid' => $e->job->uuid(), 'exception' => $e->exception::class],
            );
        });
    }

    /**
     * Kayıt, parola değiştirme ve sıfırlamada tek parola kuralı
     * (Password::defaults()). Uzunluk NIST SP 800-63B'ye göre en az 8;
     * karmaşıklık zorunluluğu yerine sızmış parolalar reddedilir.
     */
    protected function configurePasswordPolicy(): void
    {
        Password::defaults(function () {
            $policy = (array) config('auth.password_policy');
            $rule = Password::min((int) ($policy['min'] ?? 8))->max((int) ($policy['max'] ?? 255));

            return ($policy['check_breached'] ?? true) ? $rule->uncompromised() : $rule;
        });
    }

    /**
     * Log any DB query that takes 100ms or more to the 'api' channel with
     * its SQL and the originating request_id so it can be linked to the
     * surrounding API_REQUEST entry written by ApiLoggingMiddleware.
     * Bound values are never written: they are e-mail addresses, notes,
     * amounts — personal data (KVKK).
     */
    protected function configureSlowQueryLogging(): void
    {
        DB::listen(function ($query) {
            if ($query->time < 100) {
                return;
            }

            Log::channel('api')->warning('SLOW_QUERY', [
                'request_id' => app()->bound('request_id') ? app('request_id') : null,
                'duration_ms' => $query->time,
                'sql' => $query->sql,
                'connection' => $query->connectionName,
            ]);
        });
    }

    /**
     * Define the rate limiters used across the application.
     * Authenticated users: 120 req/min keyed by user id.
     * Guests: 30 req/min keyed by IP — protects against scraping
     * and helps blunt brute-force attempts across login/register.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(120)->by($request->user()->id)
                : Limit::perMinute(30)->by($request->ip());
        });

        // Adlandırılmış sınırlayıcıların sayaçları birbirinden ayrıdır; "throttle:5,1"
        // gibi sayılı sınırlar ise aynı IP için tek sayacı paylaşır.
        // Dizi gibi beklenmeyen girdiler sınırlayıcıyı çökertmesin.
        $email = fn (Request $request) => is_string($value = $request->input('email')) ? mb_strtolower(trim($value)) : '';

        // Aynı hesaba farklı IP'lerden de, aynı IP'den farklı hesaplara da sınır.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.$email($request).'|'.$request->ip()),
            Limit::perMinute(20)->by('login-ip:'.$request->ip()),
        ]);

        // Her doğrulama belirteci ayrıca en fazla 5 denemeye izin verir (TwoFactorChallenge).
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(10)->by('two-factor:'.$request->ip()));

        // Bir adrese çok sayıda IP'den bağlantı yağdırılmasın diye adres başına da saatlik sınır.
        RateLimiter::for('forgot-password', fn (Request $request) => [
            Limit::perMinute(5)->by('forgot:'.$request->ip()),
            Limit::perHour(5)->by('forgot-email:'.hash('sha256', $email($request))),
        ]);

        // Bütün verinin indirilmesi pahalı ve hassastır: kullanıcı başına saatlik sınır.
        RateLimiter::for('data-export', fn (Request $request) => Limit::perHour((int) config('accounts.export_per_hour', 3))
            ->by('export:'.($request->user()->id ?? $request->ip())));

        // İşlem listesinin dosyaya aktarılması tabloyu baştan sona okur: kullanıcı başına dakikalık sınır.
        RateLimiter::for('transactions-export', fn (Request $request) => Limit::perMinute((int) config('exports.transactions_per_minute', 6))
            ->by('transactions-export:'.($request->user()->id ?? $request->ip())));

        RateLimiter::for('reset-password', fn (Request $request) => Limit::perMinute(6)->by('reset:'.$request->ip()));
    }
}
