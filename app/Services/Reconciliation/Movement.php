<?php

namespace App\Services\Reconciliation;

/** Hesaptaki tek hareket: işlem ya da transferin bu hesaba düşen ucu. */
final readonly class Movement
{
    public function __construct(
        /** "t12" (işlem) ya da "r5" (transfer). */
        public string $key,
        /** Hesaba girerse artı, çıkarsa eksi. */
        public int $minor,
        public string $date,
        public string $name = '',
    ) {}

    public function id(): int
    {
        return (int) substr($this->key, 1);
    }

    public function isTransfer(): bool
    {
        return $this->key[0] === 'r';
    }
}
