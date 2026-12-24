<?php

namespace App\Services\Hosting;

use App\Domain\Calendar\TurkishHolidays;
use App\Services\Ops\ScheduleMonitor;
use App\Support\BusinessDate;
use App\Support\ProcessSupport;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Paylaşımlı sunucu kurulum denetimi (ADR 0033). Hiçbir şeyi değiştirmez.
 * İletiler ayarın adını söyler, değerini asla: çıktı cron e-postasıyla
 * gönderilebilir ya da destek talebine yapıştırılabilir.
 *
 * @phpstan-type Row array{status: string, name: string, message: string}
 */
class HostingCheck
{
    public const OK = 'tamam';

    public const WARN = 'uyarı';

    public const FAIL = 'hata';

    /** Paketin dosya listesi (scripts/HostingPackage.php yazar). */
    public const CHECKSUMS = 'DOSYALAR.sha256';

    public const EXTENSIONS = ['bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'iconv', 'intl', 'json', 'mbstring', 'openssl', 'pdo_mysql', 'session', 'sodium', 'tokenizer', 'xml', 'xmlreader', 'zip', 'zlib'];

    private const WRITABLE = ['storage/app', 'storage/framework/cache/data', 'storage/framework/views', 'storage/framework/sessions', 'storage/logs', 'bootstrap/cache'];

    /** Cron en geç bu kadar dakikada bir çalışmış olmalı (beş dakikalık cron + pay). */
    private const CRON_MINUTES = 15;

    public function __construct(
        private ProcessSupport $processes,
        private ScheduleMonitor $monitor,
        private Schedule $schedule,
    ) {}

    /** @return list<Row> */
    public function run(): array
    {
        return [
            ...$this->php(),
            ...$this->settings(),
            ...$this->files(),
            ...$this->database(),
            ...$this->background(),
            ...$this->calendar(),
        ];
    }

    /** @return list<Row> */
    private function php(): array
    {
        // sodium yalnızca uygulama içi şifreli yedekte kullanılır.
        $needed = config('backup.enabled') ? self::EXTENSIONS : array_diff(self::EXTENSIONS, ['sodium']);
        $missing = array_filter($needed, fn (string $name) => ! $this->extensionLoaded($name));

        return [
            $this->row(version_compare(PHP_VERSION, '8.3.0', '>='), 'PHP sürümü', PHP_VERSION, PHP_VERSION.' — en az 8.3 gerekli.'),
            $this->row($missing === [], 'PHP uzantıları', 'hepsi var', 'eksik: '.implode(', ', $missing)),
            $this->processes->available()
                ? $this->row(true, 'Alt süreç', 'açık')
                : $this->warn('Alt süreç', 'proc_open kapalı: görevler aynı süreçte çalışır; PDF ekstre ve uygulama içi yedek kullanılamaz.'),
        ];
    }

    /** @return list<Row> */
    private function settings(): array
    {
        $url = rtrim((string) config('app.url'), '/');
        $path = (string) parse_url($url, PHP_URL_PATH);

        return [
            $this->row(config('app.env') === 'production', 'APP_ENV', 'production', 'production olmalı.'),
            $this->row(! config('app.debug'), 'APP_DEBUG', 'kapalı', 'açık: hata sayfası gizli bilgileri gösterir. false yapın.'),
            $this->row((string) config('app.key') !== '', 'APP_KEY', 'var', 'yok: php artisan key:generate'),
            $this->row(str_starts_with($url, 'https://'), 'APP_URL', 'https', 'https:// ile başlayan tam adres olmalı.'),
            $this->row(rtrim((string) config('app.frontend_url'), '/') === $url, 'FRONTEND_URL', 'APP_URL ile aynı', 'APP_URL ile aynı olmalı; e-postadaki bağlantılar bunu kullanır.'),
            $this->row((bool) config('session.secure'), 'SESSION_SECURE_COOKIE', 'açık', 'true olmalı: oturum çerezi şifresiz bağlantıda gönderilmesin.'),
            $this->row(rtrim((string) config('session.path'), '/') === $path, 'SESSION_PATH', 'adresle aynı', "APP_URL'nin yolu ile aynı olmalı; yoksa çerez aynı alan adındaki öteki sitelere de gider."),
            $this->row((string) config('session.domain') === '', 'SESSION_DOMAIN', 'boş', 'null olmalı: çerez alt alanlara gönderilmesin.'),
            in_array(config('mail.default'), ['log', 'array'], true)
                ? $this->warn('MAIL_MAILER', 'e-posta gönderilmiyor: şifre sıfırlama ve hatırlatmalar ulaşmaz.')
                : $this->row(true, 'MAIL_MAILER', 'ayarlı'),
        ];
    }

    /** @return list<Row> */
    private function files(): array
    {
        $blocked = array_filter(self::WRITABLE, fn (string $path) => ! is_writable(base_path($path)));
        $exposed = preg_match('#[/\\\\](public_html|httpdocs|htdocs|www)[/\\\\]#i', base_path().'/') === 1;

        return [
            $this->row($blocked === [], 'Yazılabilir klasörler', 'hepsi', 'yok ya da yazılamıyor: '.implode(', ', $blocked)),
            $this->row(! $exposed, 'Uygulama klasörü', 'web kökünün dışında', 'web kökünün içinde: .env ve günlükler internetten okunabilir. Bir üst klasöre taşıyın.'),
            ...$this->envFile(base_path('.env')),
            ...(is_file(base_path(self::CHECKSUMS)) ? [$this->integrity(base_path(self::CHECKSUMS), base_path())] : []),
        ];
    }

    /**
     * Aynı sunucudaki öteki hesaplar .env'i okuyabiliyor mu? Windows'ta izin
     * bitleri anlamsızdır.
     *
     * @return list<Row>
     */
    public function envFile(string $file): array
    {
        if (PHP_OS_FAMILY === 'Windows' || ! is_file($file)) {
            return [];
        }

        return [$this->row((fileperms($file) & 0o077) === 0, '.env izni', 'yalnızca siz okuyabilirsiniz', 'başkaları okuyabilir: dosya iznini 600 yapın.')];
    }

    /**
     * Yükleme yarım kaldı mı? Yalnızca paketle kurulmuş sunucuda sorulur.
     *
     * @return Row
     */
    public function integrity(string $list, string $root): array
    {
        $bad = [];
        $total = 0;
        foreach (file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $hash = substr($line, 0, 64);
            $path = substr($line, 66);
            $file = $root.'/'.$path;
            $total++;
            if ($path === '' || ! is_file($file) || ! hash_equals($hash, (string) hash_file('sha256', $file))) {
                $bad[] = $path;
            }
        }

        return $this->row($bad === [] && $total > 0, 'Paket dosyaları', "{$total} dosya eksiksiz", count($bad).' dosya eksik ya da farklı. İlki: '.($bad[0] ?? '-'));
    }

    /** @return list<Row> */
    private function database(): array
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            // Sürücünün iletisi kullanıcı adını ve sunucuyu içerir: yazılmaz.
            return [$this->row(false, 'Veritabanı', '', 'bağlanılamadı. DB_* ayarlarını denetleyin.')];
        }
        $migrator = app('migrator');
        $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
        $pending = count(array_diff(array_keys($migrator->getMigrationFiles(database_path('migrations'))), $ran));

        return [
            $this->row(true, 'Veritabanı', 'bağlandı'),
            $this->row($pending === 0, 'Tablolar', 'güncel', "{$pending} geçiş bekliyor: php artisan migrate --force"),
            ...$this->tableEngines(),
        ];
    }

    /**
     * InnoDB dışındaki tablo işlemi geri alamaz ve satır kilitleyemez: yarım
     * kalan bir kayıt bakiyeyi bozar.
     *
     * @return list<Row>
     */
    private function tableEngines(): array
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return [];
        }
        $wrong = array_keys(array_filter($this->engines(), fn (string $engine) => strcasecmp($engine, 'InnoDB') !== 0));

        return [$this->row($wrong === [], 'Tablo türü', 'InnoDB', count($wrong).' tablo InnoDB değil. İlki: '.($wrong[0] ?? '-'))];
    }

    /**
     * Testte değiştirilebilsin diye ayrı.
     *
     * @return array<string, string> tablo => tür
     */
    protected function engines(): array
    {
        return DB::table('information_schema.tables')
            ->where('table_schema', DB::connection()->getDatabaseName())
            ->where('table_type', 'BASE TABLE')
            ->selectRaw('table_name AS name, engine AS engine')
            ->pluck('engine', 'name')
            ->map(fn (mixed $engine) => (string) $engine)
            ->all();
    }

    /** @return list<Row> */
    private function background(): array
    {
        try {
            $last = $this->monitor->lastSuccess($this->schedule);
        } catch (Throwable) {
            // Önbellek veritabanındaysa ve bağlantı yoksa; neden yukarıda yazılı.
            $last = null;
        }

        return [
            $last !== null && $last->gt(now()->subMinutes(self::CRON_MINUTES))
                ? $this->row(true, 'Cron', 'çalışıyor')
                : $this->warn('Cron', 'son '.self::CRON_MINUTES.' dakikada görev çalışmadı. İlk kurulumda birkaç dakika bekleyip yeniden deneyin.'),
            config('queue.default') === 'sync' || config('hosting.drain_queue')
                ? $this->row(true, 'Kuyruk', 'ayrı işçi gerekmiyor')
                : $this->warn('Kuyruk', 'QUEUE_VIA_SCHEDULE kapalı: ayrı bir kuyruk işçisi yoksa e-postalar gönderilmez.'),
        ];
    }

    /** @return list<Row> */
    private function calendar(): array
    {
        $warning = TurkishHolidays::warning(BusinessDate::today());

        return [$warning === null ? $this->row(true, 'Bayram takvimi', 'güncel') : $this->warn('Bayram takvimi', $warning)];
    }

    /** Testte değiştirilebilsin diye ayrı. */
    protected function extensionLoaded(string $name): bool
    {
        return extension_loaded($name);
    }

    /** @return Row */
    private function row(bool $ok, string $name, string $good, string $bad = ''): array
    {
        return ['status' => $ok ? self::OK : self::FAIL, 'name' => $name, 'message' => $ok ? $good : $bad];
    }

    /** @return Row */
    private function warn(string $name, string $message): array
    {
        return ['status' => self::WARN, 'name' => $name, 'message' => $message];
    }
}
