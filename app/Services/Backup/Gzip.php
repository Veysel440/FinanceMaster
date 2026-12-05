<?php

namespace App\Services\Backup;

use App\Services\Backup\Exceptions\BackupException;
use Closure;
use Generator;

/** Akış hâlinde gzip sıkıştırma ve açma; veri hiçbir zaman bütünüyle belleğe alınmaz. */
class Gzip
{
    /**
     * Yazılanı sıkıştırıp $sink'e veren bir yazıcı döndürür. Sonda
     * $finish() çağrılmalıdır.
     *
     * @param  Closure(string): void  $sink
     * @return array{0: Closure(string): void, 1: Closure(): void} [$write, $finish]
     */
    public static function encoder(Closure $sink): array
    {
        $context = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        if ($context === false) {
            throw new BackupException('Sıkıştırma başlatılamadı.');
        }

        $write = function (string $data) use ($context, $sink): void {
            $out = deflate_add($context, $data, ZLIB_NO_FLUSH);
            if ($out === false) {
                throw new BackupException('Sıkıştırma hatası.');
            }
            if ($out !== '') {
                $sink($out);
            }
        };
        $finish = function () use ($context, $sink): void {
            $out = deflate_add($context, '', ZLIB_FINISH);
            if ($out === false) {
                throw new BackupException('Sıkıştırma hatası.');
            }
            $sink($out);
        };

        return [$write, $finish];
    }

    /**
     * Sıkıştırılmış parçaları açar. Akış gzip sonu işaretine ulaşmadan biterse
     * (kesilmiş veri) ya da bozuksa BackupException fırlatır.
     *
     * @param  iterable<string>  $chunks
     * @return Generator<int, string>
     */
    public static function decode(iterable $chunks): Generator
    {
        $context = inflate_init(ZLIB_ENCODING_GZIP);
        if ($context === false) {
            throw new BackupException('Sıkıştırma açılamadı.');
        }

        foreach ($chunks as $chunk) {
            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                throw new BackupException('Sıkıştırılmış verinin sonunda fazladan veri var.');
            }
            $out = @inflate_add($context, $chunk, ZLIB_SYNC_FLUSH);
            if ($out === false) {
                throw new BackupException('Sıkıştırılmış veri bozuk.');
            }
            if ($out !== '') {
                yield $out;
            }
        }

        if (inflate_get_status($context) !== ZLIB_STREAM_END) {
            throw new BackupException('Sıkıştırılmış veri eksik.');
        }
    }
}
