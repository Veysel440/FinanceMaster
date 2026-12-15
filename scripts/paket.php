<?php

/**
 * Paylaşımlı sunucu paketi (ADR 0033, docs/paylasimli-hosting.md).
 *
 *   php scripts/paket.php [--web=public_html/finans] [--alt-php=84] [--composer=/yol/composer.phar]
 *
 * --alt-php: CloudLinux + LiteSpeed sunucuda PHP sürümünü yalnızca web
 * klasöründe seçer; hesaptaki öteki siteler etkilenmez.
 *
 * Çıktı: dist/financemaster-<commit>.zip. Hesabın ana dizininde açılır:
 *   financemaster/        uygulama (web kökünün dışında)
 *   public_html/finans/   yalnızca herkese açık dosyalar
 *
 * Paket son commit'ten yapılır; kaydedilmemiş değişiklik varsa durur.
 * .env pakete girmez ve okunmaz.
 */

use Illuminate\Filesystem\Filesystem;

require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/HostingPackage.php';

$repo = dirname(__DIR__);
$options = getopt('', ['web:', 'composer:', 'alt-php:']) ?: [];
$fs = new Filesystem;

// Kabuksuz: komut dizi olarak verilir. Hata iletileri doğrudan ekrana düşer.
$run = static function (array $command, string $cwd): string {
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => STDERR], $pipes, $cwd);
    $output = $process === false ? '' : (string) stream_get_contents($pipes[1]);
    if ($process === false || proc_close($process) !== 0) {
        throw new RuntimeException(basename($command[0])." başarısız:\n".$output);
    }

    return $output;
};
$put = static function (string $file, string $content) use ($fs): void {
    $fs->ensureDirectoryExists(dirname($file));
    if (file_put_contents($file, $content) === false) {
        throw new RuntimeException('Yazılamadı: '.basename($file));
    }
};
$copy = static fn (string $from, string $to) => $put($to, (string) file_get_contents($from));
$step = static fn (string $text) => fwrite(STDOUT, "- {$text}\n");

$stage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fm-paket-'.bin2hex(random_bytes(6));
try {
    $web = HostingPackage::webPath((string) ($options['web'] ?? 'public_html/finans'));
    $handler = isset($options['alt-php']) ? HostingPackage::phpHandler((string) $options['alt-php']) : '';
    if (trim($run(['git', 'status', '--porcelain'], $repo)) !== '') {
        throw new RuntimeException('Kaydedilmemiş değişiklik var. Önce commit edin.');
    }
    [$commit, $time] = explode(' ', trim($run(['git', 'log', '-1', '--format=%h %ct'], $repo)));

    $step("Dosyalar commit {$commit} içinden alınıyor");
    $source = $stage.'/kaynak';
    $root = $stage.'/paket';
    $app = $root.'/'.HostingPackage::APP;
    $fs->ensureDirectoryExists($source);
    $run(['git', 'archive', '--format=zip', "--output={$stage}/kaynak.zip", 'HEAD'], $repo);
    $archive = new ZipArchive;
    if ($archive->open($stage.'/kaynak.zip') !== true || ! $archive->extractTo($source)) {
        throw new RuntimeException('git arşivi açılamadı.');
    }
    $archive->close();
    foreach (HostingPackage::files($source) as $name => $file) {
        if (HostingPackage::allowed($name)) {
            $copy($file, "{$app}/{$name}");
        } elseif (str_starts_with($name, 'public/') && $name !== 'public/index.php') {
            $copy($file, "{$root}/{$web}/".substr($name, 7));
        }
    }
    $copy($source.'/.env.shared.example', $app.'/.env.example');
    $put($app.'/.htaccess', HostingPackage::denyAll());
    $put("{$root}/{$web}/index.php", HostingPackage::index($web));

    $put("{$root}/{$web}/.htaccess", $handler.HostingPackage::httpsRedirect().file_get_contents($source.'/public/.htaccess'));

    $step('PHP paketleri kuruluyor (geliştirme araçları hariç)');
    $composer = (string) ($options['composer'] ?? 'composer');
    if (str_ends_with($composer, '.phar')) {
        // Göreli adla: Windows'ta php.exe argümandaki Türkçe harfli yolu okuyamaz.
        $copy($composer, $stage.'/composer.phar');
        $composer = [PHP_BINARY, '../../composer.phar'];
    } else {
        $composer = [$composer];
    }
    $run([...$composer, 'install', '--no-dev', '--no-scripts', '--no-interaction', '--no-progress', '--prefer-dist', '--optimize-autoloader'], $app);

    $step('Arayüz derleniyor');
    $run(['node', 'node_modules/vite/bin/vite.js', 'build'], $repo);
    if (! $fs->copyDirectory($repo.'/public/build', "{$root}/{$web}/build")) {
        throw new RuntimeException('Derleme çıktısı kopyalanamadı.');
    }

    $put($app.'/'.HostingPackage::CHECKSUMS, HostingPackage::checksums($app));

    $step('Yasak dosya taraması ve arşiv');
    $fs->ensureDirectoryExists($repo.'/dist');
    $target = "{$repo}/dist/financemaster-{$commit}".($handler === '' ? '' : '-alt'.$options['alt-php']).'.zip';
    $count = HostingPackage::zip($root, $target, (int) $time);
    $hash = (string) hash_file('sha256', $target);
    $put($target.'.sha256', $hash.'  '.basename($target)."\n");
    $step(sprintf('%s (%d dosya, %.1f MB)', 'dist/'.basename($target), $count, filesize($target) / 1048576));
    $step('SHA-256: '.$hash);
    $code = 0;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    $code = 1;
} finally {
    $fs->deleteDirectory($stage);
}
exit($code);
