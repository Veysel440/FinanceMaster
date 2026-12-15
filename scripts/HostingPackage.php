<?php

/**
 * Paylaşımlı sunucu paketinin kuralları (ADR 0033). Yalnızca izin verilen
 * yollar girer; arşiv yazılmadan önce yasak dosya ve gizli değer aranır.
 * Uygulamayla dağıtılmaz; scripts/paket.php ve testler kullanır.
 */
final class HostingPackage
{
    /** Uygulama klasörü: web kökünün dışında durur. */
    public const APP = 'financemaster';

    public const CHECKSUMS = 'DOSYALAR.sha256';

    /** Depodan uygulama klasörüne giren yollar. Yeni bir kök klasör kendiliğinden girmez. */
    public const ALLOWED = ['app/', 'artisan', 'bin/', 'bootstrap/', 'composer.json', 'composer.lock', 'config/', 'database/migrations/', 'LICENSE', 'resources/icons/', 'resources/lang/', 'resources/views/', 'routes/', 'storage/'];

    /** Bizim dosyalarımızda (vendor dışı) hiçbir koşulda olmaması gerekenler. */
    private const FORBIDDEN = '#(^|/)(\.env(?!\.example$)[^/]*|\.git|\.github|\.claude|CLAUDE\.md|AGENTS\.md|node_modules|tests|auth\.json|hot)(/|$)|\.(key|pem|sql|sqlite|log|bak|zip|enc)$#i';

    /** vendor içinde de yasak. */
    private const FORBIDDEN_ANYWHERE = '#(^|/)(\.env|auth\.json|\.git)(/|$)#i';

    private const SECRET = '#APP_KEY=base64:[A-Za-z0-9+/]{20}|-----BEGIN [A-Z ]*PRIVATE KEY-----|^(?:DB|MAIL|REDIS)_PASSWORD=(?!null\s*$)\S+#m';

    /** CSS'te alan adının köküne bakan dosya adresi: url(/build/x.woff2). */
    private const ROOT_URL = '#url\(\s*["\']?/#i';

    public static function allowed(string $path): bool
    {
        foreach (self::ALLOWED as $rule) {
            if ($path === $rule || (str_ends_with($rule, '/') && str_starts_with($path, $rule))) {
                return true;
            }
        }

        return false;
    }

    /** @throws InvalidArgumentException */
    public static function webPath(string $path): string
    {
        $path = trim($path, '/');
        if (preg_match('#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$#D', $path) !== 1 || explode('/', $path)[0] === self::APP) {
            throw new InvalidArgumentException('Web klasörü public_html/finans biçiminde olmalı.');
        }

        return $path;
    }

    /** Web klasöründeki index.php: uygulamayı web kökünün dışından yükler. */
    public static function index(string $webPath): string
    {
        $up = substr_count($webPath, '/') + 1;
        $app = self::APP;

        return <<<PHP
            <?php

            use Illuminate\\Foundation\\Application;
            use Illuminate\\Http\\Request;

            define('LARAVEL_START', microtime(true));
            header_remove('X-Powered-By');

            // Uygulama web kökünün dışındadır; burada yalnızca herkese açık dosyalar durur.
            \$base = dirname(__DIR__, {$up}).'/{$app}';

            if (file_exists(\$maintenance = \$base.'/storage/framework/maintenance.php')) {
                require \$maintenance;
            }

            require \$base.'/vendor/autoload.php';

            /** @var Application \$app */
            \$app = require_once \$base.'/bootstrap/app.php';
            \$app->usePublicPath(__DIR__);

            \$app->handleRequest(Request::capture());

            PHP;
    }

    /**
     * Web klasörünün .htaccess'inin başına eklenir: PHP sürümü yalnızca bu
     * klasörde değişir, hesaptaki öteki siteler varsayılanda kalır
     * (CloudLinux alt-php + LiteSpeed). Örnek: '84' → PHP 8.4.
     *
     * @throws InvalidArgumentException
     */
    public static function phpHandler(string $version): string
    {
        if (preg_match('/^[89]\d$/D', $version) !== 1 || (int) $version < 83) {
            throw new InvalidArgumentException('--alt-php en az 83 olmalı (PHP 8.3), noktasız yazılır.');
        }

        return "# PHP sürümü yalnızca bu klasörde (hesabın varsayılanı değişmez).\nAddHandler application/x-httpd-alt-php{$version}___lsphp .php\n\n";
    }

    /**
     * Web klasörünün .htaccess'ine eklenir. Alt klasördeki RewriteEngine, üst
     * klasörün HTTPS yönlendirmesini devre dışı bırakır; oturum çerezi http'de
     * gönderilmediği için giriş orada çalışmaz.
     */
    public static function httpsRedirect(): string
    {
        return <<<'HTACCESS'
            <IfModule mod_rewrite.c>
                RewriteEngine On
                RewriteCond %{HTTPS} !=on
                RewriteCond %{HTTP:X-Forwarded-Proto} !=https
                RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
            </IfModule>


            HTACCESS;
    }

    /** Uygulama klasörü yanlışlıkla web köküne açılırsa hiçbir dosya verilmesin. */
    public static function denyAll(): string
    {
        return "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n";
    }

    /**
     * Pakette olmaması gereken dosyalar.
     *
     * @param  array<string, string>  $files  arşiv yolu => diskteki dosya
     * @return list<string>
     */
    public static function violations(array $files): array
    {
        $bad = [];
        foreach ($files as $name => $file) {
            $vendor = str_starts_with($name, self::APP.'/vendor/');
            if (preg_match($vendor ? self::FORBIDDEN_ANYWHERE : self::FORBIDDEN, $name) === 1) {
                $bad[] = $name.' (yasak dosya)';
            } elseif (preg_match('#^'.self::APP.'/(storage|bootstrap/cache)/#', $name) === 1 && ! in_array(basename($name), ['.gitignore', '.gitkeep'], true)) {
                $bad[] = $name.' (çalışma verisi)';
            } elseif (! $vendor && preg_match(self::SECRET, (string) file_get_contents($file)) === 1) {
                $bad[] = $name.' (gizli değer)';
            } elseif (! $vendor && str_ends_with($name, '.css') && preg_match(self::ROOT_URL, (string) file_get_contents($file)) === 1) {
                $bad[] = $name.' (kök adres: alt klasörde bulunamaz)';
            }
        }

        return $bad;
    }

    /** @return array<string, string> göreli yol => dosya, ada göre sıralı */
    public static function files(string $root): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isLink()) {
                throw new RuntimeException('Pakette sembolik bağ olamaz: '.$file->getFilename());
            }
            $files[str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1))] = $file->getPathname();
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    /** Sunucuda yüklemenin eksiksiz olduğunu finance:hosting:check bununla denetler. */
    public static function checksums(string $appRoot): string
    {
        $lines = '';
        foreach (self::files($appRoot) as $name => $file) {
            if ($name !== self::CHECKSUMS) {
                $lines .= hash_file('sha256', $file).'  '.$name."\n";
            }
        }

        return $lines;
    }

    /**
     * Arşivi yazar; yasak dosya varsa hiç yazmaz. Sıra ve zaman damgası
     * sabittir: aynı commit aynı arşivi verir.
     */
    public static function zip(string $root, string $target, int $time): int
    {
        $files = self::files($root);
        if (($bad = self::violations($files)) !== []) {
            throw new RuntimeException("Paket yazılmadı:\n  ".implode("\n  ", array_slice($bad, 0, 20)));
        }

        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Arşiv açılamadı.');
        }
        foreach ($files as $name => $file) {
            $zip->addFile($file, $name);
            $zip->setMtimeName($name, $time);
            // Yalnızca sahibi yazabilir; sunucuda herkese yazılabilir dosya kalmasın.
            $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0100644 << 16);
        }
        if (! $zip->close()) {
            throw new RuntimeException('Arşiv yazılamadı.');
        }

        return count($files);
    }
}
