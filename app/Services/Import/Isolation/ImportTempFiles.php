<?php

namespace App\Services\Import\Isolation;

use FilesystemIterator;
use RuntimeException;

/**
 * Ayrıştırma sırasında diske yazılan ham ekstre kopyaları (ADR 0031).
 *
 * - Ayrı bir dizin: sistem geçici dizininin altında, yalnızca sahibine açık
 *   (0700). Dizin başka bir kullanıcıya aitse, sembolik bağsa ya da başkasına
 *   açıksa kullanılmaz (paylaşılan /tmp'de önceden kurulmuş tuzak dizin).
 * - Dosyalar 0600 açılır; içerik yazılınca hold() ile üzerinde paylaşımlı
 *   flock tutulur (Windows'ta flock zorunludur: paylaşımlı kilit yazmayı da
 *   engeller). Yazma ile kilit arasındaki dosya, yaş eşiğinin çok altında
 *   olduğu için temizliğe girmez.
 * - prune(): belirtilen süreden eski ve kimsenin tutmadığı (özel kilit
 *   alınabilen) dosyaları siler. Etkin bir ayrıştırmanın dosyası kilitli
 *   olduğu için silinmez. SIGKILL ve bellek dolmasında kapanış işlevi de
 *   çalışmaz; geride kalanı bu temizlik alır.
 */
final class ImportTempFiles
{
    private const PREFIX = 'fmi'; // Windows'ta tempnam öneki 3 karaktere kısaltır.

    public function __construct(private string $directory) {}

    public static function default(): self
    {
        return new self(rtrim(sys_get_temp_dir(), '\\/').DIRECTORY_SEPARATOR.'financemaster-import');
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * Yeni, boş, yalnızca sahibine açık bir dosya açar.
     *
     * @return array{0: string, 1: resource}
     */
    public function create(): array
    {
        $this->prepare();
        $path = tempnam($this->directory, self::PREFIX);
        if ($path === false || realpath(dirname($path)) !== realpath($this->directory)) {
            // tempnam dizin kullanılamazsa sistem dizinine düşer: oraya yazılmaz.
            if (is_string($path)) {
                @unlink($path);
            }

            throw new RuntimeException('Geçici dosya oluşturulamadı.');
        }
        @chmod($path, 0600);
        $handle = fopen($path, 'r+b');
        if ($handle === false) {
            @unlink($path);

            throw new RuntimeException('Geçici dosya açılamadı.');
        }

        return [$path, $handle];
    }

    /**
     * Dosyayı kullanımda işaretler: temizlik onu silmez.
     *
     * @param  resource  $handle
     */
    public function hold($handle): bool
    {
        return flock($handle, LOCK_SH);
    }

    /** @param resource|null $handle */
    public function remove(string $path, $handle = null): void
    {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
        @unlink($path);
    }

    /** @return int Silinen dosya sayısı. */
    public function prune(int $maxAgeSeconds): int
    {
        if (! is_dir($this->directory) || ! $this->isSafe()) {
            return 0;
        }

        $removed = 0;
        $cutoff = time() - $maxAgeSeconds;
        foreach (new FilesystemIterator($this->directory, FilesystemIterator::SKIP_DOTS) as $file) {
            /** @var \SplFileInfo $file */
            if (! $file->isFile() || $file->isLink() || ! str_starts_with($file->getFilename(), self::PREFIX) || $file->getMTime() > $cutoff) {
                continue;
            }
            $path = $file->getPathname();
            $handle = @fopen($path, 'r');
            if ($handle === false) {
                continue;
            }
            // Kullanımdaki dosyanın paylaşımlı kilidi varken özel kilit alınamaz.
            if (! flock($handle, LOCK_EX | LOCK_NB)) {
                fclose($handle);

                continue;
            }
            // Windows açık dosyayı silmez: önce kapatılır (kısa bir yarış
            // penceresi; üretim Linux'tur ve orada açık dosya da silinir).
            if (DIRECTORY_SEPARATOR === '\\') {
                flock($handle, LOCK_UN);
                fclose($handle);
                $handle = null;
            }
            if (@unlink($path)) {
                $removed++;
            }
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        return $removed;
    }

    private function prepare(): void
    {
        if (! is_dir($this->directory) && ! @mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
            throw new RuntimeException('Geçici dizin oluşturulamadı.');
        }
        if (! $this->isSafe()) {
            throw new RuntimeException('Geçici dizin güvenli değil.');
        }
    }

    /** Sembolik bağ değil, bu sürecin kullanıcısına ait, başkasına kapalı. */
    private function isSafe(): bool
    {
        if (is_link($this->directory)) {
            return false;
        }
        if (DIRECTORY_SEPARATOR === '\\' || ! function_exists('posix_geteuid')) {
            // Windows'ta izin bitleri anlamsız; kullanıcı geçici dizini zaten kişiye özel.
            return true;
        }
        clearstatcache(true, $this->directory);
        $owner = fileowner($this->directory);
        $perms = fileperms($this->directory);
        if ($owner !== posix_geteuid() || $perms === false) {
            return false;
        }
        if (($perms & 0077) !== 0) {
            // Kendi dizinimiz ama başkasına açık: daraltılır.
            return @chmod($this->directory, 0700);
        }

        return true;
    }
}
