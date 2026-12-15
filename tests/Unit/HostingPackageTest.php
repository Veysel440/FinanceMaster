<?php

namespace Tests\Unit;

use App\Services\Hosting\HostingCheck;
use HostingPackage;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

require_once __DIR__.'/../../scripts/HostingPackage.php';

/** Paylaşımlı sunucu paketi (ADR 0033): gizli ya da gereksiz dosya girmez. */
class HostingPackageTest extends TestCase
{
    private string $dir;

    private string $root;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fm-paket-test-'.bin2hex(random_bytes(4));
        $this->root = $this->dir.DIRECTORY_SEPARATOR.'paket';
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->dir);
    }

    private function put(string $name, string $content = 'x'): void
    {
        $file = $this->root.'/'.$name;
        (new Filesystem)->ensureDirectoryExists(dirname($file));
        file_put_contents($file, $content);
    }

    public function test_only_listed_paths_are_allowed(): void
    {
        foreach (['app/Models/User.php', 'artisan', 'resources/views/a.blade.php', 'storage/logs/.gitkeep'] as $path) {
            $this->assertTrue(HostingPackage::allowed($path), $path);
        }
        foreach (['.env', '.env.example', 'tests/TestCase.php', 'docs/a.md', 'compose.yaml', 'database/seeders/DemoSeeder.php', 'finance-master-frontend/package.json', 'artisan2', 'app2/a.php', 'public/index.php', 'README.md'] as $path) {
            $this->assertFalse(HostingPackage::allowed($path), $path);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function forbidden(): array
    {
        return [
            '.env' => ['financemaster/.env', 'x'],
            '.env yedeği' => ['financemaster/.env.production', 'x'],
            'web klasöründe .env' => ['public_html/finans/.env', 'x'],
            'gizli anahtar' => ['financemaster/yedek.key', 'x'],
            'veritabanı dökümü' => ['financemaster/app/yedek.sql', 'x'],
            'günlük' => ['financemaster/storage/logs/laravel.log', 'x'],
            'kullanıcı dosyası' => ['financemaster/storage/app/public/profile-photos/a.png', 'x'],
            'önbelleğe alınmış ayar' => ['financemaster/bootstrap/cache/config.php', 'x'],
            'vite geliştirme dosyası' => ['public_html/finans/hot', 'x'],
            'test' => ['financemaster/tests/A.php', 'x'],
            'composer kimliği vendor içinde' => ['financemaster/vendor/a/auth.json', 'x'],
            'doldurulmuş parola' => ['financemaster/.env.example', "A=1\nDB_PASSWORD=abc\n"],
            'doldurulmuş anahtar' => ['financemaster/config/a.php', 'APP_KEY=base64:'.str_repeat('Ab1', 8)],
        ];
    }

    #[DataProvider('forbidden')]
    public function test_forbidden_file_stops_the_package(string $name, string $content): void
    {
        $this->put('financemaster/app/iyi.php');
        $this->put($name, $content);

        try {
            HostingPackage::zip($this->root, $this->dir.'/a.zip', 1_700_000_000);
            $this->fail('Paket yazılmamalıydı.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($name, $e->getMessage());
            $this->assertStringNotContainsString('iyi.php', $e->getMessage());
        }
        $this->assertFileDoesNotExist($this->dir.'/a.zip');
    }

    public function test_clean_package_is_reproducible_and_checksums_match(): void
    {
        $this->put('financemaster/.env.example', (string) file_get_contents(__DIR__.'/../../.env.shared.example'));
        $this->put('financemaster/storage/logs/.gitkeep', '');
        $this->put('public_html/finans/index.php', HostingPackage::index('public_html/finans'));
        $sums = HostingPackage::checksums($this->root.'/financemaster');
        $this->assertStringContainsString(hash('sha256', '').'  storage/logs/.gitkeep', $sums);
        $this->assertSame(HostingCheck::CHECKSUMS, HostingPackage::CHECKSUMS);

        $this->assertSame(3, HostingPackage::zip($this->root, $this->dir.'/1.zip', 1_700_000_000));
        touch($this->root.'/public_html/finans/index.php', 1_600_000_000);
        HostingPackage::zip($this->root, $this->dir.'/2.zip', 1_700_000_000);
        $this->assertFileEquals($this->dir.'/1.zip', $this->dir.'/2.zip');

        $zip = new ZipArchive;
        $zip->open($this->dir.'/1.zip');
        $this->assertNotFalse($zip->locateName('public_html/finans/index.php'));
        $zip->close();
    }

    public function test_http_is_redirected_before_the_application_runs(): void
    {
        $rules = HostingPackage::httpsRedirect();
        $this->assertStringContainsString("RewriteCond %{HTTPS} !=on\n", $rules);
        $this->assertStringContainsString('RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]', $rules);
        $this->assertStringEndsWith("</IfModule>\n\n", $rules);
        $this->assertStringContainsString('$handler.HostingPackage::httpsRedirect().file_get_contents(', (string) file_get_contents(__DIR__.'/../../scripts/paket.php'));
    }

    public function test_css_must_not_point_to_the_domain_root(): void
    {
        $name = 'public_html/finans/build/assets/app.css';
        foreach (['url(/build/a.woff2)' => 1, 'url( "/a.png")' => 1, "URL('//baska.test/a.png')" => 1, 'url(./a.woff2)' => 0, 'url(data:image/png;base64,/9j/)' => 0] as $css => $count) {
            $this->put($name, "a{src:{$css}}");
            $this->assertCount($count, HostingPackage::violations([$name => $this->root.'/'.$name]), $css);
        }
        $this->assertStringContainsString("base: './'", (string) file_get_contents(__DIR__.'/../../vite.config.js'));
    }

    public function test_index_points_outside_web_root(): void
    {
        $this->assertStringContainsString("dirname(__DIR__, 2).'/financemaster'", HostingPackage::index('public_html/finans'));
        $this->assertStringContainsString("dirname(__DIR__, 1).'/financemaster'", HostingPackage::index('public_html'));
    }

    public function test_php_handler_is_limited_to_supported_versions(): void
    {
        $this->assertStringContainsString("AddHandler application/x-httpd-alt-php84___lsphp .php\n", HostingPackage::phpHandler('84'));
        $this->assertStringContainsString('alt-php83___lsphp', HostingPackage::phpHandler('83'));
        foreach (['82', '8.4', '84 x', "84\n", '', '840'] as $bad) {
            try {
                HostingPackage::phpHandler($bad);
                $accepted = true;
            } catch (InvalidArgumentException) {
                $accepted = false;
            }
            $this->assertFalse($accepted, $bad);
        }
    }

    public function test_web_path_is_validated(): void
    {
        $this->assertSame('public_html/finans', HostingPackage::webPath('/public_html/finans/'));
        foreach (['', '../x', 'a/../b', 'financemaster/public', "a'b", 'a b', "a\n"] as $bad) {
            try {
                HostingPackage::webPath($bad);
                $accepted = true;
            } catch (InvalidArgumentException) {
                $accepted = false;
            }
            $this->assertFalse($accepted, $bad);
        }
    }
}
