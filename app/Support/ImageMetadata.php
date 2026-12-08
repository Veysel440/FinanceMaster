<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Yüklenen JPEG ve PNG dosyalarından gömülü üst veriyi (EXIF, XMP, IPTC,
 * yorum, metin parçaları) atar. Telefon fotoğraflarının EXIF bölümü çekim
 * yerinin koordinatlarını, cihaz modelini ve seri numarasını taşır; profil
 * fotoğrafı herkese açık diskte durduğu için bunlar sızmamalı (KVKK).
 *
 * Görüntü yeniden kodlanmaz (sunucu imajında GD yok, kalite de düşmez):
 * dosya bölüm bölüm okunur ve yalnızca görüntüyü çizmek için gereken
 * bölümler yazılır. Bozuk ya da tanınmayan dosya reddedilir.
 *
 * JPEG'de yalnızca yön bilgisi korunur: EXIF atılınca dik çekilen fotoğraf
 * yan görünürdü. Yön 1'den farklıysa içinde yalnızca yön etiketi olan en
 * küçük EXIF bölümü yeniden yazılır.
 */
final class ImageMetadata
{
    /** Korunan PNG parçaları dışındakilerden atılacak olanlar. */
    private const PNG_DROP = ['eXIf', 'tEXt', 'iTXt', 'zTXt', 'tIME'];

    private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    /** @throws InvalidArgumentException Dosya JPEG ya da PNG değilse veya bozuksa. */
    public static function strip(string $bytes): string
    {
        if (str_starts_with($bytes, "\xFF\xD8")) {
            return self::jpeg($bytes);
        }
        if (str_starts_with($bytes, self::PNG_SIGNATURE)) {
            return self::png($bytes);
        }

        throw new InvalidArgumentException('Desteklenmeyen görüntü biçimi.');
    }

    private static function jpeg(string $bytes): string
    {
        $length = strlen($bytes);
        $out = "\xFF\xD8";
        $orientation = null;
        // Yön bölümü SOI'den (ve varsa hemen ardındaki JFIF'ten) sonra yazılır.
        $insertAt = 2;
        $pos = 2;

        while ($pos < $length) {
            if ($bytes[$pos] !== "\xFF") {
                throw new InvalidArgumentException('Bozuk JPEG bölümü.');
            }
            // Bölümler arasında dolgu olarak birden çok 0xFF gelebilir.
            while ($pos < $length && $bytes[$pos] === "\xFF") {
                $pos++;
            }
            if ($pos >= $length) {
                break;
            }
            $marker = ord($bytes[$pos]);
            $pos++;

            // Uzunluğu olmayan işaretler.
            if ($marker === 0xD9) {
                break; // Görüntü verisinden (SOS) önce biten dosya.
            }
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                $out .= "\xFF".chr($marker);

                continue;
            }

            if ($pos + 2 > $length) {
                throw new InvalidArgumentException('Bozuk JPEG bölümü.');
            }
            $size = unpack('n', substr($bytes, $pos, 2))[1];
            if ($size < 2 || $pos + $size > $length) {
                throw new InvalidArgumentException('Bozuk JPEG bölümü.');
            }
            $payload = substr($bytes, $pos + 2, $size - 2);
            $segment = "\xFF".chr($marker).substr($bytes, $pos, $size);
            $pos += $size;

            if ($marker === 0xDA) {
                // Taramanın başı: buradan sonrası sıkıştırılmış görüntü verisidir.
                return substr($out, 0, $insertAt).self::orientationSegment($orientation)
                    .substr($out, $insertAt).$segment.substr($bytes, $pos);
            }

            if ($marker === 0xE1 && str_starts_with($payload, "Exif\0\0")) {
                $orientation = self::readOrientation(substr($payload, 6)) ?? $orientation;

                continue;
            }

            if (self::keepJpegSegment($marker, $payload)) {
                if ($marker === 0xE0 && $out === "\xFF\xD8") {
                    $insertAt = 2 + strlen($segment);
                }
                $out .= $segment;
            }
        }

        throw new InvalidArgumentException('JPEG görüntü verisi içermiyor.');
    }

    /**
     * APP0 (JFIF), APP2'deki renk profili ve APP14 (Adobe, CMYK renk dönüşümü)
     * görüntünün doğru çizilmesi için gerekir; diğer APPn bölümleri (EXIF,
     * XMP, IPTC, üretici notları) ve yorumlar (COM) atılır.
     */
    private static function keepJpegSegment(int $marker, string $payload): bool
    {
        return match (true) {
            $marker === 0xE0 => true,
            $marker === 0xE2 => str_starts_with($payload, "ICC_PROFILE\0"),
            $marker === 0xEE => str_starts_with($payload, 'Adobe'),
            $marker >= 0xE1 && $marker <= 0xEF, $marker === 0xFE => false,
            default => true,
        };
    }

    /** TIFF başlıklı EXIF verisinden yön etiketini (0x0112) okur. */
    private static function readOrientation(string $tiff): ?int
    {
        if (strlen($tiff) < 8) {
            return null;
        }
        $order = substr($tiff, 0, 2);
        if ($order !== 'II' && $order !== 'MM') {
            return null;
        }
        $short = $order === 'II' ? 'v' : 'n';
        $long = $order === 'II' ? 'V' : 'N';

        $ifd = unpack($long, substr($tiff, 4, 4))[1];
        if ($ifd < 8 || $ifd + 2 > strlen($tiff)) {
            return null;
        }
        $count = unpack($short, substr($tiff, $ifd, 2))[1];
        for ($i = 0; $i < min($count, 512); $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($entry + 12 > strlen($tiff)) {
                return null;
            }
            if (unpack($short, substr($tiff, $entry, 2))[1] === 0x0112) {
                $value = unpack($short, substr($tiff, $entry + 8, 2))[1];

                return $value >= 1 && $value <= 8 ? $value : null;
            }
        }

        return null;
    }

    /** Yalnızca yön etiketi taşıyan en küçük EXIF bölümü; yön 1 ya da bilinmiyorsa boş. */
    private static function orientationSegment(?int $orientation): string
    {
        if ($orientation === null || $orientation === 1) {
            return '';
        }

        $tiff = 'MM'.pack('n', 42).pack('N', 8)
            .pack('n', 1)
            .pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', $orientation).pack('n', 0)
            .pack('N', 0);
        $payload = "Exif\0\0".$tiff;

        return "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
    }

    private static function png(string $bytes): string
    {
        $length = strlen($bytes);
        $out = self::PNG_SIGNATURE;
        $pos = 8;

        while ($pos + 12 <= $length) {
            $size = unpack('N', substr($bytes, $pos, 4))[1];
            $type = substr($bytes, $pos + 4, 4);
            if (preg_match('/^[A-Za-z]{4}$/', $type) !== 1 || $pos + 12 + $size > $length) {
                throw new InvalidArgumentException('Bozuk PNG parçası.');
            }

            $chunk = substr($bytes, $pos, 12 + $size);
            $pos += 12 + $size;

            if (! in_array($type, self::PNG_DROP, true)) {
                $out .= $chunk;
            }
            if ($type === 'IEND') {
                return $out;
            }
        }

        throw new InvalidArgumentException('PNG dosyası eksik.');
    }
}
