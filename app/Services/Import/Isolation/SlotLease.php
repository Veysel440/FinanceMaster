<?php

namespace App\Services\Import\Isolation;

/**
 * Tutulan bir ayrıştırma yuvası. release() çağrılmasa da nesne yok
 * edildiğinde ya da süreç bittiğinde kilit düşer.
 */
final class SlotLease
{
    /** @param resource $handle */
    public function __construct(private $handle) {}

    public function release(): void
    {
        if (is_resource($this->handle)) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
        }
    }

    public function __destruct()
    {
        $this->release();
    }
}
