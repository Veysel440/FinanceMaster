<?php

namespace Tests\Feature\Hosting;

use App\Services\Hosting\HostingCheck;
use App\Services\Ops\ScheduleMonitor;
use App\Support\ProcessSupport;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** finance:hosting:check (ADR 0033): yanlış ayarı bulur, hiçbir değeri göstermez. */
class HostingCheckTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'GIZLI-DEGER-5521';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.env' => 'production', 'app.debug' => false, 'app.key' => self::SECRET,
            'app.url' => 'https://ornek.test/finans', 'app.frontend_url' => 'https://ornek.test/finans/',
            'session.secure' => true, 'session.path' => '/finans', 'session.domain' => null,
            'mail.default' => 'smtp', 'mail.mailers.smtp.password' => self::SECRET,
            'queue.default' => 'database', 'hosting.drain_queue' => true,
        ]);
    }

    /** @return array<string, string> ad => durum */
    private function statuses(): array
    {
        return array_column($this->app->make(HostingCheck::class)->run(), 'status', 'name');
    }

    public function test_good_setup_has_no_errors(): void
    {
        $statuses = $this->statuses();
        // Testin koştuğu makinenin uzantıları ve klasörü denetimin konusu değil.
        unset($statuses['PHP uzantıları'], $statuses['Uygulama klasörü'], $statuses['Yazılabilir klasörler'], $statuses['.env izni']);

        $this->assertNotContains(HostingCheck::FAIL, $statuses);
        $this->assertSame(HostingCheck::WARN, $statuses['Cron']);
    }

    public function test_holiday_table_warns_a_year_before_it_ends(): void
    {
        $this->travelTo('2029-12-31 12:00:00');
        $this->assertSame(HostingCheck::OK, $this->statuses()['Bayram takvimi']);
        $this->travelTo('2030-01-01 12:00:00');
        $this->assertSame(HostingCheck::WARN, $this->statuses()['Bayram takvimi']);
    }

    public function test_each_wrong_setting_is_found(): void
    {
        $wrong = [
            'APP_ENV' => ['app.env' => 'local'],
            'APP_DEBUG' => ['app.debug' => true],
            'APP_KEY' => ['app.key' => ''],
            'APP_URL' => ['app.url' => 'http://ornek.test/finans'],
            'FRONTEND_URL' => ['app.frontend_url' => 'https://ornek.test'],
            'SESSION_SECURE_COOKIE' => ['session.secure' => null],
            'SESSION_PATH' => ['session.path' => '/'],
            'SESSION_DOMAIN' => ['session.domain' => 'ornek.test'],
        ];
        foreach ($wrong as $name => $change) {
            $key = array_key_first($change);
            $before = config($key);
            config($change);
            $this->assertSame(HostingCheck::FAIL, $this->statuses()[$name], $name);
            config([$key => $before]);
        }

        config(['mail.default' => 'log', 'hosting.drain_queue' => false]);
        $this->assertSame(HostingCheck::WARN, $this->statuses()['MAIL_MAILER']);
        $this->assertSame(HostingCheck::WARN, $this->statuses()['Kuyruk']);
    }

    public function test_pending_migration_fails(): void
    {
        DB::table('migrations')->where('id', DB::table('migrations')->max('id'))->delete();
        $this->assertSame(HostingCheck::FAIL, $this->statuses()['Tablolar']);
    }

    public function test_sodium_is_required_only_for_encrypted_backups(): void
    {
        $check = new class($this->app->make(ProcessSupport::class), $this->app->make(ScheduleMonitor::class), $this->app->make(Schedule::class)) extends HostingCheck
        {
            /** @var list<string> */
            public array $absent = ['sodium'];

            protected function extensionLoaded(string $name): bool
            {
                return ! in_array($name, $this->absent, true);
            }
        };
        $status = fn () => array_column($check->run(), 'status', 'name')['PHP uzantıları'];

        config(['backup.enabled' => false]);
        $this->assertSame(HostingCheck::OK, $status());
        config(['backup.enabled' => true]);
        $this->assertSame(HostingCheck::FAIL, $status());
        config(['backup.enabled' => false]);
        $check->absent = ['sodium', 'mbstring'];
        $this->assertSame(HostingCheck::FAIL, $status());
    }

    public function test_every_table_is_innodb_whatever_the_server_default_is(): void
    {
        $this->assertSame('InnoDB', config('database.connections.mysql.engine'));
        $this->assertSame('InnoDB', config('database.connections.mariadb.engine'));
        $this->assertSame(HostingCheck::OK, $this->statuses()['Tablo türü']);

        $check = new class($this->app->make(ProcessSupport::class), $this->app->make(ScheduleMonitor::class), $this->app->make(Schedule::class)) extends HostingCheck
        {
            protected function engines(): array
            {
                return [...parent::engines(), 'transactions' => 'MyISAM'];
            }
        };
        $row = collect($check->run())->firstWhere('name', 'Tablo türü');
        $this->assertSame(HostingCheck::FAIL, $row['status']);
        $this->assertStringContainsString('transactions', implode(' ', $row));
    }

    /** Koda yeni bir uzantı bağımlılığı girerse denetim listesi de onu bilmeli. */
    public function test_extension_list_covers_the_code(): void
    {
        $uses = ['bcmath' => '/\bbc(?:add|sub|mul|div|mod|comp|pow|sqrt|round)\(/', 'sodium' => '/\bsodium_/', 'mbstring' => '/\bmb_/', 'zip' => '/\bZipArchive\b/', 'xmlreader' => '/\bXMLReader\b/', 'xmlwriter' => '/\bXMLWriter\b/', 'intl' => '/\b(?:NumberFormatter|Collator|Normalizer|IntlDateFormatter|Transliterator)\b/', 'gd' => '/\bimagecreate/', 'gmp' => '/\bgmp_/', 'pcntl' => '/\bpcntl_\w+\(/', 'exif' => '/\bexif_/', 'curl' => '/\bcurl_/', 'iconv' => '/\biconv/'];
        $used = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $code = php_strip_whitespace($file->getPathname());
            foreach ($uses as $extension => $pattern) {
                if (preg_match($pattern, $code) === 1) {
                    $used[$extension] = true;
                }
            }
        }

        $this->assertArrayHasKey('bcmath', $used);
        $this->assertSame([], array_diff(array_keys($used), HostingCheck::EXTENSIONS));
    }

    public function test_env_readable_by_others_is_found(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Windows dosya izin bitlerini tutmaz.');
        }
        $file = (string) tempnam(sys_get_temp_dir(), 'env');
        $check = $this->app->make(HostingCheck::class);
        chmod($file, 0o644);
        $open = $check->envFile($file)[0]['status'];
        chmod($file, 0o600);
        clearstatcache();
        $closed = $check->envFile($file)[0]['status'];
        unlink($file);

        $this->assertSame([HostingCheck::FAIL, HostingCheck::OK], [$open, $closed]);
    }

    public function test_partial_upload_is_found(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fm-butunluk-'.bin2hex(random_bytes(4));
        mkdir($root);
        file_put_contents($root.'/a.php', 'tam');
        file_put_contents($root.'/liste', hash('sha256', 'tam')."  a.php\n");
        $check = $this->app->make(HostingCheck::class);

        $this->assertSame(HostingCheck::OK, $check->integrity($root.'/liste', $root)['status']);
        file_put_contents($root.'/a.php', 'ta');
        $cut = $check->integrity($root.'/liste', $root);
        unlink($root.'/a.php');
        $missing = $check->integrity($root.'/liste', $root);
        file_put_contents($root.'/liste', '');
        $empty = $check->integrity($root.'/liste', $root);
        unlink($root.'/liste');
        rmdir($root);

        $this->assertSame(HostingCheck::FAIL, $cut['status']);
        $this->assertStringContainsString('a.php', $cut['message']);
        $this->assertSame(HostingCheck::FAIL, $missing['status']);
        $this->assertSame(HostingCheck::FAIL, $empty['status']);
    }

    public function test_output_never_contains_values(): void
    {
        config(['app.debug' => true]);
        $this->assertSame(1, Artisan::call('finance:hosting:check'));
        $good = Artisan::output();
        $this->assertStringContainsString('[HATA] APP_DEBUG', $good);

        $default = config('database.default');
        config([
            'database.connections.bozuk' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => self::SECRET, 'username' => self::SECRET, 'password' => self::SECRET, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => ''],
            'database.default' => 'bozuk',
        ]);
        $this->assertSame(1, Artisan::call('finance:hosting:check'));
        $broken = Artisan::output();
        config(['database.default' => $default]);

        $this->assertStringContainsString('[HATA] Veritabanı', $broken);
        $this->assertStringNotContainsString(self::SECRET, $good.$broken);
    }
}
