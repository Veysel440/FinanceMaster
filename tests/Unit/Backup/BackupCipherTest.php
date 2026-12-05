<?php

namespace Tests\Unit\Backup;

use App\Services\Backup\BackupCipher;
use App\Services\Backup\Exceptions\BackupException;
use App\Services\Backup\Gzip;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('sodium')]
class BackupCipherTest extends TestCase
{
    private BackupCipher $cipher;

    /** @var array{public: string, secret: string} */
    private array $keys;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cipher = new BackupCipher;
        $this->keys = $this->cipher->generateKeyPair();
    }

    /** @param  list<string>  $writes */
    private function encrypt(array $writes, ?string $publicKey = null): string
    {
        $out = fopen('php://memory', 'w+b');
        $stream = $this->cipher->encryptor($out, $publicKey ?? $this->keys['public']);
        foreach ($writes as $data) {
            $stream->write($data);
        }
        $stream->close();
        rewind($out);

        return (string) stream_get_contents($out);
    }

    private function decrypt(string $encrypted, ?string $secret = null): string
    {
        $in = fopen('php://memory', 'w+b');
        fwrite($in, $encrypted);
        rewind($in);

        return implode('', iterator_to_array($this->cipher->decrypt($in, $secret ?? $this->keys['secret']), false));
    }

    /** @return array<string, array{0: list<string>}> */
    public static function payloads(): array
    {
        return [
            'boş' => [[]],
            'tek bayt' => [['x']],
            'tam bir parça' => [[str_repeat('a', BackupCipher::CHUNK)]],
            'parça sınırını aşan' => [[str_repeat('b', BackupCipher::CHUNK + 1)]],
            'çok sayıda küçük yazma' => [array_fill(0, 3000, "INSERT INTO t VALUES (1,'çğış');\n")],
            'birkaç büyük parça' => [[random_bytes(BackupCipher::CHUNK * 3 + 123)]],
        ];
    }

    /** @param  list<string>  $writes */
    #[DataProvider('payloads')]
    public function test_round_trip(array $writes): void
    {
        $encrypted = $this->encrypt($writes);

        $this->assertSame(implode('', $writes), $this->decrypt($encrypted));
    }

    public function test_ciphertext_reveals_nothing_and_differs_every_time(): void
    {
        $plain = str_repeat('gizli-maaş-bilgisi ', 1000);
        $first = $this->encrypt([$plain]);
        $second = $this->encrypt([$plain]);

        $this->assertStringStartsWith(BackupCipher::MAGIC, $first);
        $this->assertStringNotContainsString('gizli', $first);
        $this->assertNotSame($first, $second, 'Her dosya kendi rastgele anahtarıyla şifrelenmeli.');
    }

    public function test_cannot_be_opened_with_another_key(): void
    {
        $encrypted = $this->encrypt(['veri']);
        $other = $this->cipher->generateKeyPair();

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('başka bir anahtarla');
        $this->decrypt($encrypted, $other['secret']);
    }

    public function test_server_side_public_key_cannot_decrypt(): void
    {
        $encrypted = $this->encrypt(['veri']);

        // Açık anahtar gizli anahtar dosyası yerine verilirse çözme başlamaz bile.
        $this->expectException(BackupException::class);
        $this->decrypt($encrypted, $this->keys['public']);
    }

    /** @return array<string, array{0: int}> */
    public static function tamperOffsets(): array
    {
        return [
            'sürüm baytı' => [4],
            'anahtar kimliği' => [6],
            'mühürlü anahtar' => [40],
            'akış başlığı' => [BackupCipher::HEADER_BYTES - 1],
            'ilk parçanın uzunluğu' => [BackupCipher::HEADER_BYTES + 2],
            'ilk parçanın içi' => [BackupCipher::HEADER_BYTES + 10],
            'son bayt' => [-1],
        ];
    }

    #[DataProvider('tamperOffsets')]
    public function test_any_changed_byte_is_detected(int $offset): void
    {
        $encrypted = $this->encrypt([str_repeat('veri', 30000)]);
        $position = $offset < 0 ? strlen($encrypted) + $offset : $offset;
        $encrypted[$position] = chr(ord($encrypted[$position]) ^ 0x01);

        $this->expectException(BackupException::class);
        $this->decrypt($encrypted);
    }

    public function test_truncated_file_is_detected_even_at_a_chunk_boundary(): void
    {
        $encrypted = $this->encrypt([str_repeat('z', BackupCipher::CHUNK * 2 + 10)]);

        // Son parça (FINAL etiketli) tamamen atılır: kalan her parça kendi başına geçerlidir.
        $lastFrame = 4 + 10 + 17;
        $truncated = substr($encrypted, 0, -$lastFrame);

        try {
            $this->decrypt($truncated);
            $this->fail('Kesilmiş dosya kabul edildi.');
        } catch (BackupException $e) {
            $this->assertStringContainsString('eksik', $e->getMessage());
        }
    }

    public function test_appended_data_is_rejected(): void
    {
        $encrypted = $this->encrypt(['veri']).'fazla';

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('fazladan veri');
        $this->decrypt($encrypted);
    }

    public function test_reordered_chunks_are_rejected(): void
    {
        $encrypted = $this->encrypt([str_repeat('a', BackupCipher::CHUNK).str_repeat('b', BackupCipher::CHUNK).'c']);
        $header = substr($encrypted, 0, BackupCipher::HEADER_BYTES);
        $frame = 4 + BackupCipher::CHUNK + 17;
        $first = substr($encrypted, BackupCipher::HEADER_BYTES, $frame);
        $second = substr($encrypted, BackupCipher::HEADER_BYTES + $frame, $frame);
        $rest = substr($encrypted, BackupCipher::HEADER_BYTES + 2 * $frame);

        $this->expectException(BackupException::class);
        $this->decrypt($header.$second.$first.$rest);
    }

    public function test_header_cannot_be_swapped_between_files(): void
    {
        $a = $this->encrypt(['birinci dosya']);
        $b = $this->encrypt(['ikinci dosya']);
        $mixed = substr($a, 0, BackupCipher::HEADER_BYTES).substr($b, BackupCipher::HEADER_BYTES);

        $this->expectException(BackupException::class);
        $this->decrypt($mixed);
    }

    public function test_oversized_chunk_length_is_rejected_before_reading(): void
    {
        $encrypted = $this->encrypt(['veri']);
        $forged = substr($encrypted, 0, BackupCipher::HEADER_BYTES).pack('N', 0x7FFFFFFF);

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('geçersiz uzunlukta');
        $this->decrypt($forged);
    }

    public function test_not_a_backup_file(): void
    {
        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('FinanceMaster yedeği değil');
        $this->decrypt("-- MySQL dump\nCREATE TABLE x;");
    }

    public function test_invalid_keys_are_rejected(): void
    {
        $this->expectException(BackupException::class);
        $this->encrypt(['veri'], base64_encode('kısa'));
    }

    public function test_key_id_matches_between_public_key_and_secret_file(): void
    {
        $this->assertSame(
            $this->cipher->keyId($this->keys['public']),
            $this->cipher->keyId($this->cipher->publicKeyOf($this->keys['secret'])),
        );
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $this->cipher->keyId($this->keys['public']));
    }

    public function test_gzip_round_trip_and_truncation(): void
    {
        $collected = '';
        [$write, $finish] = Gzip::encoder(function (string $chunk) use (&$collected) {
            $collected .= $chunk;
        });
        $plain = str_repeat("satır çğüşıö\n", 20000);
        foreach (str_split($plain, 1000) as $piece) {
            $write($piece);
        }
        $finish();

        $this->assertLessThan(strlen($plain) / 10, strlen($collected));
        $this->assertSame($plain, implode('', iterator_to_array(Gzip::decode(str_split($collected, 777)), false)));

        $this->expectException(BackupException::class);
        iterator_to_array(Gzip::decode([substr($collected, 0, -10)]), false);
    }

    public function test_gzip_rejects_garbage(): void
    {
        $this->expectException(BackupException::class);
        iterator_to_array(Gzip::decode(['bu gzip değil']), false);
    }
}
