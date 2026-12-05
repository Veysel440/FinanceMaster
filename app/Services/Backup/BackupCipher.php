<?php

namespace App\Services\Backup;

use App\Services\Backup\Exceptions\BackupException;
use Generator;

/**
 * Yedek dosyalarının şifrelenmesi (libsodium).
 *
 * Her dosya için rastgele bir simetrik anahtar üretilir ve alıcının açık
 * anahtarıyla mühürlenir (crypto_box_seal, X25519). Veri bu anahtarla
 * XChaCha20-Poly1305 "secretstream" ile 64 KiB'lık parçalar hâlinde
 * şifrelenir. Böylece:
 *
 * - Sunucuda yalnızca açık anahtar durur; sunucu yedek alabilir ama kendi
 *   aldığı yedeği çözemez. Gizli anahtar sunucu dışında saklanır.
 * - Her parça ayrıca doğrulanır; tek bir bayt değişirse çözme durur.
 * - Son parça FINAL etiketi taşır: kesilmiş (yarım) dosya fark edilir.
 * - Bütün başlık her parçaya ek doğrulanmış veri (AD) olarak bağlanır;
 *   başlık başka dosyanınkiyle değiştirilemez.
 * - Bellek kullanımı dosya boyutundan bağımsızdır.
 *
 * Biçim:
 *   "FMBK" | sürüm (1 bayt) | anahtar kimliği (8) | mühürlü anahtar (80)
 *   | secretstream başlığı (24) | { uzunluk (uint32, big-endian) | parça }*
 *
 * Not: mühürlü kutu göndereni doğrulamaz; açık anahtarı bilen herkes geçerli
 * bir şifreli dosya üretebilir. Yedeğin bu sunucudan geldiğini manifest
 * imzası kanıtlar (BackupManager).
 */
class BackupCipher
{
    public const MAGIC = 'FMBK';

    public const VERSION = 1;

    public const CHUNK = 65536;

    // Eklenti yüklenmemişken de sınıf okunabilsin diye sodium sabitleri yerine sayılar.
    private const KEY_BYTES = 32;            // SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES

    private const SEAL_BYTES = 48;           // SODIUM_CRYPTO_BOX_SEALBYTES

    private const STREAM_HEADER_BYTES = 24;  // SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES

    private const ABYTES = 17;               // SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES

    private const KEY_ID_BYTES = 8;

    public const HEADER_BYTES = 4 + 1 + self::KEY_ID_BYTES + self::KEY_BYTES + self::SEAL_BYTES + self::STREAM_HEADER_BYTES;

    /**
     * Yeni bir anahtar çifti. 'public' sunucuya (BACKUP_PUBLIC_KEY), 'secret'
     * yalnızca geri yükleme yapacak kişiye verilir.
     *
     * @return array{public: string, secret: string} base64
     */
    public function generateKeyPair(): array
    {
        $this->ensureSodium();
        $pair = sodium_crypto_box_keypair();
        $result = [
            'public' => base64_encode(sodium_crypto_box_publickey($pair)),
            'secret' => base64_encode($pair),
        ];
        sodium_memzero($pair);

        return $result;
    }

    /** Anahtarın kısa kimliği (onaltılık): hangi anahtarın gerektiğini söylemek için. */
    public function keyId(string $publicKey): string
    {
        return bin2hex($this->rawKeyId($this->decodePublicKey($publicKey)));
    }

    /** Gizli anahtar dosyasındaki çiftin açık anahtarı. */
    public function publicKeyOf(string $keyPair): string
    {
        return base64_encode(sodium_crypto_box_publickey($this->decodeKeyPair($keyPair)));
    }

    /**
     * @param  resource  $out
     */
    public function encryptor($out, string $publicKey): EncryptingStream
    {
        $this->ensureSodium();
        $public = $this->decodePublicKey($publicKey);

        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        [$state, $streamHeader] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        $sealed = sodium_crypto_box_seal($key, $public);
        sodium_memzero($key);

        $header = self::MAGIC.chr(self::VERSION).$this->rawKeyId($public).$sealed.$streamHeader;
        self::writeAll($out, $header);

        return new EncryptingStream($out, $state, $header);
    }

    /**
     * Şifreli akışı çözer ve düz metni parça parça verir. Herhangi bir
     * doğrulama hatasında (yanlış anahtar, değiştirilmiş ya da kesilmiş
     * dosya, sonda fazladan veri) BackupException fırlatır. Hata ortada da
     * çıkabileceğinden, çıktıyı geri alınamaz bir yere yazmadan önce akışın
     * tamamı bir kez doğrulanmalıdır.
     *
     * @param  resource  $in
     * @return Generator<int, string>
     */
    public function decrypt($in, string $keyPair): Generator
    {
        $this->ensureSodium();
        $pair = $this->decodeKeyPair($keyPair);

        $header = self::readExact($in, self::HEADER_BYTES);
        if (strlen($header) < self::HEADER_BYTES || ! str_starts_with($header, self::MAGIC)) {
            throw new BackupException('Bu dosya bir FinanceMaster yedeği değil ya da başı eksik.');
        }
        if (ord($header[4]) !== self::VERSION) {
            throw new BackupException('Desteklenmeyen yedek sürümü: '.ord($header[4]).'.');
        }

        $offset = 5;
        $keyId = substr($header, $offset, self::KEY_ID_BYTES);
        $offset += self::KEY_ID_BYTES;
        $expected = $this->rawKeyId(sodium_crypto_box_publickey($pair));
        if (! hash_equals($expected, $keyId)) {
            throw new BackupException('Yedek başka bir anahtarla şifrelenmiş (anahtar kimliği '.bin2hex($keyId).').');
        }

        $sealed = substr($header, $offset, self::KEY_BYTES + self::SEAL_BYTES);
        $offset += self::KEY_BYTES + self::SEAL_BYTES;
        $streamHeader = substr($header, $offset, self::STREAM_HEADER_BYTES);

        $key = sodium_crypto_box_seal_open($sealed, $pair);
        sodium_memzero($pair);
        if ($key === false) {
            throw new BackupException('Yedeğin anahtarı açılamadı: dosya bozuk ya da anahtar yanlış.');
        }

        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($streamHeader, $key);
        sodium_memzero($key);

        $index = 0;
        while (true) {
            $lengthBytes = self::readExact($in, 4);
            if (strlen($lengthBytes) < 4) {
                throw new BackupException('Yedek dosyası eksik: son parça yok (dosya kesilmiş olabilir).');
            }
            $length = unpack('N', $lengthBytes)[1];
            if ($length < self::ABYTES || $length > self::CHUNK + self::ABYTES) {
                throw new BackupException("Yedeğin {$index}. parçası geçersiz uzunlukta.");
            }

            $cipher = self::readExact($in, $length);
            if (strlen($cipher) < $length) {
                throw new BackupException('Yedek dosyası eksik: son parça yarım.');
            }

            $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $cipher, $header);
            if ($result === false) {
                throw new BackupException("Yedeğin {$index}. parçası doğrulanamadı: dosya değiştirilmiş ya da bozuk.");
            }

            [$plain, $tag] = $result;
            if ($plain !== '') {
                yield $plain;
            }
            $index++;

            if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                break;
            }
        }

        if (self::readExact($in, 1) !== '') {
            throw new BackupException('Yedek dosyasının sonunda fazladan veri var.');
        }
    }

    /**
     * @param  resource  $stream
     */
    public static function writeAll($stream, string $data): void
    {
        $length = strlen($data);
        $written = 0;
        while ($written < $length) {
            $n = fwrite($stream, substr($data, $written));
            if ($n === false || $n === 0) {
                throw new BackupException('Yedek yazılamadı (disk dolu ya da akış kapalı).');
            }
            $written += $n;
        }
    }

    /**
     * @param  resource  $stream
     */
    private static function readExact($stream, int $length): string
    {
        $data = '';
        while (strlen($data) < $length && ! feof($stream)) {
            $chunk = fread($stream, $length - strlen($data));
            if ($chunk === false) {
                break;
            }
            $data .= $chunk;
        }

        return $data;
    }

    private function rawKeyId(string $rawPublicKey): string
    {
        return substr(hash('sha256', $rawPublicKey, true), 0, self::KEY_ID_BYTES);
    }

    private function decodePublicKey(string $publicKey): string
    {
        $raw = base64_decode(trim($publicKey), true);
        if ($raw === false || strlen($raw) !== 32) {
            throw new BackupException('Yedek açık anahtarı geçersiz (BACKUP_PUBLIC_KEY).');
        }

        return $raw;
    }

    private function decodeKeyPair(string $keyPair): string
    {
        $raw = base64_decode(trim($keyPair), true);
        if ($raw === false || strlen($raw) !== 64) {
            throw new BackupException('Gizli anahtar dosyası geçersiz.');
        }

        return $raw;
    }

    private function ensureSodium(): void
    {
        if (! extension_loaded('sodium')) {
            throw new BackupException('PHP sodium eklentisi yüklü değil; yedekler şifrelenemez.');
        }
    }
}
