<?php

namespace App\Services\Import\Xlsx;

/**
 * Açık bir akışı XMLReader'a verir. XMLReader::fromStream PHP 8.4 ister;
 * XMLReader::open ise adres alır ve adresi akış sarmalayıcısıyla açar.
 *
 * Adres tek kullanımlıktır ve yalnızca bu sınıfın verdiği kimlikle açılır:
 * dosyanın içindeki bir adres buradan başka bir akışa ulaşamaz.
 */
final class XmlStreamWrapper
{
    private const SCHEME = 'fm-xlsx-part';

    /** @var array<string, resource> */
    private static array $pending = [];

    /** @var resource|null PHP'nin sarmalayıcıya atadığı bağlam */
    public $context;

    /** @var resource */
    private $stream;

    /** @param  resource  $stream */
    public static function register($stream): string
    {
        if (! in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, self::class);
        }
        $id = bin2hex(random_bytes(16));
        self::$pending[$id] = $stream;

        return self::SCHEME.'://'.$id;
    }

    /** Açılamayan adresin akışı bellekte kalmasın. */
    public static function forget(string $uri): void
    {
        unset(self::$pending[substr($uri, strlen(self::SCHEME) + 3)]);
    }

    public function stream_open(string $path, string $mode): bool
    {
        $id = substr($path, strlen(self::SCHEME) + 3);
        if (! isset(self::$pending[$id]) || ! str_starts_with($mode, 'r') || str_contains($mode, '+')) {
            return false;
        }
        $this->stream = self::$pending[$id];
        unset(self::$pending[$id]);

        return true;
    }

    public function stream_read(int $count): string
    {
        return (string) fread($this->stream, max(1, $count));
    }

    public function stream_eof(): bool
    {
        return feof($this->stream);
    }

    /** Asıl akışı açan kapatır. */
    public function stream_close(): void {}

    /** @return array<int|string, int> */
    public function stream_stat(): array
    {
        return [];
    }

    /**
     * libxml açmadan önce adresin var olup olmadığını sorar.
     *
     * @return array<int|string, int>|false
     */
    public function url_stat(string $path): array|false
    {
        return isset(self::$pending[substr($path, strlen(self::SCHEME) + 3)]) ? [] : false;
    }
}
