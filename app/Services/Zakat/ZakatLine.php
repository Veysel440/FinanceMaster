<?php

namespace App\Services\Zakat;

use App\Services\NetWorth\Position;

/** Zekât hesabının bir satırı. */
final readonly class ZakatLine
{
    public function __construct(
        public string $key,
        public Position $position,
        public bool $debt,
        /** TL kuruşu, hep artı; kuru bilinmiyorsa null. Borçta yalnızca bir yıl içinde ödenecek kısımdır. */
        public ?int $minor,
        public bool $default,
        public bool $counted,
    ) {}
}
