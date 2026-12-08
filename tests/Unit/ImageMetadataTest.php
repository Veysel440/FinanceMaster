<?php

namespace Tests\Unit;

use App\Support\ImageMetadata;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ImageMetadataTest extends TestCase
{
    /** 1×1 JPEG: SOI, APP0 (JFIF), DQT, SOF, DHT, SOS, veri, EOI. */
    private static function jpeg(): string
    {
        return (string) base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAMCAgICAgMCAgIDAwMDBAYEBAQEBAgGBgUGCQgKCgkICQkKDA8MCgsOCwkJDRENDg8QEBEQCgwSExIQEw8QEBD/yQALCAABAAEBAREA/8wABgAQEAX/2gAIAQEAAD8A0s8g/9k=');
    }

    private static function segment(int $marker, string $payload): string
    {
        return "\xFF".chr($marker).pack('n', strlen($payload) + 2).$payload;
    }

    /** SOI ile JFIF arasına bölümler ekler (telefonlar EXIF'i en başa yazar). */
    private static function withSegments(string ...$segments): string
    {
        $jpeg = self::jpeg();

        return substr($jpeg, 0, 2).implode('', $segments).substr($jpeg, 2);
    }

    /** Yön etiketli, konum alanı da olan küçük bir EXIF (TIFF, Intel sırası). */
    private static function exif(int $orientation): string
    {
        $tiff = 'II'.pack('v', 42).pack('V', 8)
            .pack('v', 2)
            .pack('v', 0x0112).pack('v', 3).pack('V', 1).pack('v', $orientation).pack('v', 0)
            .pack('v', 0x8825).pack('v', 4).pack('V', 1).pack('V', 38)
            .pack('V', 0)
            .'GPSLatitude 41.0082';

        return "Exif\0\0".$tiff;
    }

    public function test_location_is_removed_but_orientation_is_kept(): void
    {
        $clean = ImageMetadata::strip(self::withSegments(self::segment(0xE1, self::exif(6))));

        $this->assertStringNotContainsString('GPSLatitude', $clean);
        $this->assertNotFalse(getimagesizefromstring($clean));
        // Yeni EXIF yalnızca yön etiketini taşır ve JFIF'ten hemen sonra gelir.
        $app0 = 2 + 2 + unpack('n', substr($clean, 4, 2))[1];
        $this->assertSame("\xFF\xE1", substr($clean, $app0, 2));
        $this->assertStringContainsString("Exif\0\0MM", $clean);
        $this->assertStringContainsString(pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', 6), $clean);
    }

    public function test_upright_photo_gets_no_exif_at_all(): void
    {
        $clean = ImageMetadata::strip(self::withSegments(self::segment(0xE1, self::exif(1))));

        $this->assertStringNotContainsString('Exif', $clean);
        $this->assertSame(self::jpeg(), $clean);
    }

    public function test_xmp_iptc_and_comments_are_removed_colour_profile_is_kept(): void
    {
        $xmp = self::segment(0xE1, 'http://ns.adobe.com/xap/1.0/'."\0".'<x:xmpmeta>Konum</x:xmpmeta>');
        $iptc = self::segment(0xED, 'Photoshop 3.0'."\0".'8BIM Yazar Adı');
        $comment = self::segment(0xFE, 'Çeken: Ayşe');
        $icc = self::segment(0xE2, "ICC_PROFILE\0\x01\x01profil");
        $flashpix = self::segment(0xE2, "FPXR\0gizli");

        $clean = ImageMetadata::strip(self::withSegments($xmp, $iptc, $comment, $icc, $flashpix));

        foreach (['xmpmeta', '8BIM', 'Ayşe', 'FPXR'] as $gone) {
            $this->assertStringNotContainsString($gone, $clean);
        }
        $this->assertStringContainsString('ICC_PROFILE', $clean);
        $this->assertNotFalse(getimagesizefromstring($clean));
    }

    public function test_png_text_and_exif_chunks_are_removed(): void
    {
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $dirty = substr($png, 0, 33).$chunk('tEXt', "Author\0Ayşe").$chunk('eXIf', 'MM GPSLatitude').$chunk('iTXt', 'konum').substr($png, 33);

        $clean = ImageMetadata::strip($dirty);

        $this->assertSame($png, $clean);
    }

    /** @return array<string, array{string}> */
    public static function brokenFiles(): array
    {
        $jpeg = self::jpeg();

        return [
            'boş' => [''],
            'gif' => ['GIF89a'.str_repeat("\0", 20)],
            'kesik jpeg' => [substr($jpeg, 0, 30)],
            'görüntüsüz jpeg' => ["\xFF\xD8\xFF\xD9"],
            'uzunluğu taşan bölüm' => ["\xFF\xD8\xFF\xE1\xFF\xFF".'Exif'],
            'uzunluğu taşan tarama başlığı' => ["\xFF\xD8\xFF\xDA\xFF\xFF".'abc'],
            'kesik png' => [substr((string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='), 0, 40)],
        ];
    }

    #[DataProvider('brokenFiles')]
    public function test_broken_or_unknown_files_are_rejected(string $bytes): void
    {
        $this->expectException(InvalidArgumentException::class);

        ImageMetadata::strip($bytes);
    }
}
