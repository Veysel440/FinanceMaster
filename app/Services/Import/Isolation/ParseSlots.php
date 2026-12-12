<?php

namespace App\Services\Import\Isolation;

use Closure;
use RuntimeException;

/**
 * Tüm kullanıcılar için aynı anda en fazla N ayrıştırma (ADR 0031).
 *
 * Her yuva bir kilit dosyasıdır; yuva, dosya üzerindeki özel flock kilidi
 * alınarak tutulur. flock atomiktir ve süreçler (ve FrankenPHP iş
 * parçacıkları: kilit, açık dosya tanımına bağlıdır) arasında geçerlidir.
 * Kilidi tutan süreç ya da iş parçacığı nasıl biterse bitsin (istisna,
 * süre aşımı, bellek dolması, SIGKILL) işletim sistemi dosyayı kapatır ve
 * kilit kendiliğinden düşer: yuva kalıcı olarak takılmaz, temizlik gerekmez.
 *
 * Kapsam tek sunucudur (aynı dizini gören süreçler). Birden fazla uygulama
 * sunucusuna geçilirse paylaşılan bir kilit gerekir; bugünkü yığında yok.
 */
final class ParseSlots
{
    /** Boş yuva aranırken iki deneme arası (mikrosaniye). */
    private const POLL_MICROSECONDS = 50_000;

    public function __construct(
        private string $directory,
        private int $slots,
        private float $waitSeconds,
    ) {}

    /**
     * Bir yuva alır, işi çalıştırır, yuvayı bırakır.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     *
     * @throws ParserBusy Süre içinde yuva boşalmazsa.
     */
    public function run(Closure $work): mixed
    {
        $lease = $this->acquire();
        try {
            return $work();
        } finally {
            $lease->release();
        }
    }

    /** @throws ParserBusy */
    public function acquire(): SlotLease
    {
        $this->prepareDirectory();
        $deadline = microtime(true) + max(0.0, $this->waitSeconds);
        // Yuvalar her denemede farklı yerden taranır: hep ilk yuvaya yığılma olmaz.
        $offset = random_int(0, $this->slots - 1);

        do {
            for ($i = 0; $i < $this->slots; $i++) {
                $lease = $this->tryLock(($offset + $i) % $this->slots);
                if ($lease !== null) {
                    return $lease;
                }
            }
            if (microtime(true) >= $deadline) {
                throw new ParserBusy;
            }
            usleep(self::POLL_MICROSECONDS);
        } while (true);
    }

    private function tryLock(int $slot): ?SlotLease
    {
        $path = $this->directory.DIRECTORY_SEPARATOR."slot-{$slot}.lock";
        $handle = @fopen($path, 'c');
        if ($handle === false) {
            throw new RuntimeException('Ayrıştırma yuvası açılamadı.');
        }
        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return new SlotLease($handle);
    }

    private function prepareDirectory(): void
    {
        if (! is_dir($this->directory) && ! @mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
            throw new RuntimeException('Ayrıştırma yuvası dizini oluşturulamadı.');
        }
    }
}
