<?php

namespace App\Services\Backup;

use App\Services\Backup\Contracts\FileArchiver;
use App\Services\Backup\Exceptions\BackupException;
use Closure;
use FilesystemIterator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class TarFileArchiver implements FileArchiver
{
    public function archive(string $directory, Closure $onChunk): void
    {
        if (! is_dir($directory)) {
            File::ensureDirectoryExists($directory);
        }

        StreamingProcess::run([
            (string) config('backup.binaries.tar'),
            '-czf', '-',
            '-C', dirname($directory),
            basename($directory),
        ], onOutput: $onChunk);
    }

    public function restore(iterable $archive, string $directory): string
    {
        $parent = dirname($directory);
        $name = basename($directory);
        $staging = $parent.DIRECTORY_SEPARATOR.'.restore-'.Str::random(12);
        File::ensureDirectoryExists($staging, 0700);

        try {
            StreamingProcess::run([
                (string) config('backup.binaries.tar'),
                '-xzf', '-',
                '-C', $staging,
            ], input: $archive);

            $this->assertSafe($staging, $name);

            $previous = $directory.'.before-restore-'.now()->format('Ymd-His');
            if (is_dir($directory) && ! rename($directory, $previous)) {
                throw new BackupException("Mevcut klasör kenara alınamadı: {$directory}");
            }
            if (! rename($staging.DIRECTORY_SEPARATOR.$name, $directory)) {
                // Eski hâline döndür: kullanıcı dosyasız kalmasın.
                is_dir($previous) && rename($previous, $directory);
                throw new BackupException("Geri yüklenen klasör yerine konamadı: {$directory}");
            }

            return $previous;
        } finally {
            File::deleteDirectory($staging);
        }
    }

    /**
     * Arşivden yalnızca beklenen klasör çıkmalı; içinde sembolik bağ ya da
     * olağan dışı dosya bulunmamalı. Bağ, geri yüklemeden sonra klasör
     * dışındaki bir dosyaya yazılmasına ya da onun sunulmasına yol açabilirdi.
     */
    private function assertSafe(string $staging, string $name): void
    {
        $entries = array_values(array_diff((array) scandir($staging), ['.', '..']));
        if ($entries !== [$name] || ! is_dir($staging.DIRECTORY_SEPARATOR.$name) || is_link($staging.DIRECTORY_SEPARATOR.$name)) {
            throw new BackupException("Dosya arşivi beklenmeyen içerik taşıyor (yalnızca '{$name}' klasörü olmalı).");
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($staging.DIRECTORY_SEPARATOR.$name, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isLink() || (! $item->isFile() && ! $item->isDir())) {
                throw new BackupException('Dosya arşivinde izin verilmeyen bir öğe var: '.$item->getFilename());
            }
        }
    }
}
