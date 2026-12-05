<?php

namespace App\Services\Backup;

use App\Services\Backup\Exceptions\BackupException;

/**
 * BackupCipher::encryptor() tarafından açılır. Yazılan veri 64 KiB'lık
 * parçalar hâlinde şifrelenip akışa eklenir; close() son parçayı FINAL
 * etiketiyle yazar. close() çağrılmayan dosya çözülürken "eksik" sayılır.
 */
class EncryptingStream
{
    private string $buffer = '';

    private bool $closed = false;

    /**
     * @param  resource  $out
     */
    public function __construct(
        private $out,
        // close() anahtar durumunu bellekten siler (sodium_memzero null yapar).
        private ?string $state,
        private string $header,
    ) {}

    public function write(string $data): void
    {
        if ($this->closed) {
            throw new BackupException('Kapatılmış yedek akışına yazılamaz.');
        }

        $this->buffer .= $data;
        while (strlen($this->buffer) > BackupCipher::CHUNK) {
            $this->push(substr($this->buffer, 0, BackupCipher::CHUNK), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
            $this->buffer = substr($this->buffer, BackupCipher::CHUNK);
        }
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->push($this->buffer, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
        $this->buffer = '';
        $this->closed = true;
        sodium_memzero($this->state);
    }

    private function push(string $plain, int $tag): void
    {
        if ($this->state === null) {
            throw new BackupException('Kapatılmış yedek akışına yazılamaz.');
        }
        $cipher = sodium_crypto_secretstream_xchacha20poly1305_push($this->state, $plain, $this->header, $tag);
        BackupCipher::writeAll($this->out, pack('N', strlen($cipher)).$cipher);
    }
}
