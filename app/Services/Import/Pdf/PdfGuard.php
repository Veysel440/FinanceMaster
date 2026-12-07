<?php

namespace App\Services\Import\Pdf;

use App\Services\Import\InvalidStatementFile;

/**
 * PDF ayrıştırılmadan önce ham baytlar üzerinde ucuz denetimler (ADR 0020).
 *
 * PDF güvenilmeyen ve karmaşık bir biçimdir: küçük bir dosya sıkıştırılmış
 * akışlarla yüzlerce MB'a açılabilir (sıkıştırma bombası). Kütüphanenin akış
 * başına sınırı vardır ama akış sayısıyla çarpılır; bu yüzden bütün akışların
 * açılmış toplam boyutu burada, belleğe yazılmadan sayılır.
 */
class PdfGuard
{
    /** Bütün akışlar açıldığında en fazla bu kadar bayt. */
    public const MAX_INFLATED_BYTES = 48 * 1024 * 1024;

    /** Dosyadaki en fazla akış sayısı. */
    public const MAX_STREAMS = 3000;

    /** Açma, girdiyi bu büyüklükte parçalarla besler: tek adımda çıkış ~4 MB'ı geçemez. */
    private const CHUNK = 4096;

    public static function isPdf(string $bytes): bool
    {
        // Belirtime göre başlık ilk 1024 baytın içinde olabilir.
        $at = strpos(substr($bytes, 0, 1024), '%PDF-');

        return $at !== false;
    }

    /** @throws InvalidStatementFile */
    public function check(string $bytes): void
    {
        if (! self::isPdf($bytes)) {
            throw new InvalidStatementFile(InvalidStatementFile::PDF_UNREADABLE);
        }
        if (preg_match('/\/Encrypt\s+\d+\s+\d+\s+R/', $bytes) === 1 || preg_match('/\/Encrypt\s*<</', $bytes) === 1) {
            throw new InvalidStatementFile(InvalidStatementFile::PDF_ENCRYPTED);
        }

        // Bütçe yalnızca zlib akışlarını sayabilir. Kütüphanenin açabildiği diğer
        // filtreler (LZW, RunLength) ve zincirler (ASCII85 + Flate gibi: zlib verisi
        // önce metin olarak kodlanır, ilk bakışta sıkıştırılmış görünmez) bütçeyi
        // atlatırdı; banka ekstreleri bunları kullanmaz, reddedilir.
        if (preg_match('/\/(?:LZWDecode|RunLengthDecode|ASCII85Decode|ASCIIHexDecode)\b/', $bytes) === 1) {
            throw new InvalidStatementFile(InvalidStatementFile::PDF_TOO_COMPLEX);
        }

        // "endstream" de "stream" ile biter; akış başı sayılmamalı.
        $streams = preg_match_all('/(?<!end)stream\r?\n/', $bytes, $matches, PREG_OFFSET_CAPTURE);
        if ($streams > self::MAX_STREAMS) {
            throw new InvalidStatementFile(InvalidStatementFile::PDF_TOO_COMPLEX);
        }

        $budget = self::MAX_INFLATED_BYTES;
        foreach ($matches[0] as [$token, $offset]) {
            $start = $offset + strlen($token);
            $end = strpos($bytes, 'endstream', $start);
            if ($end === false) {
                break;
            }
            $budget -= $this->inflatedSize(substr($bytes, $start, $end - $start), $budget);
            if ($budget < 0) {
                throw new InvalidStatementFile(InvalidStatementFile::PDF_TOO_COMPLEX);
            }
        }
    }

    /**
     * Akışın zlib ile açılmış boyutu; sıkıştırılmamış ya da başka biçimdeki
     * akışlar 0 sayılır (kütüphane onları açmaz). Sınır aşılırsa erken döner.
     */
    private function inflatedSize(string $data, int $limit): int
    {
        // zlib başlığı: CMF 0x78 (deflate, 32K pencere).
        if ($data === '' || $data[0] !== "\x78") {
            return 0;
        }

        $context = @inflate_init(ZLIB_ENCODING_DEFLATE);
        if ($context === false) {
            return 0;
        }

        $size = 0;
        $length = strlen($data);
        for ($i = 0; $i < $length; $i += self::CHUNK) {
            $out = @inflate_add($context, substr($data, $i, self::CHUNK), ZLIB_SYNC_FLUSH);
            if ($out === false) {
                return $size;
            }
            $size += strlen($out);
            if ($size > $limit) {
                return $size;
            }
            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                break;
            }
        }

        return $size;
    }
}
