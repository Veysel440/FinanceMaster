<?php

namespace App\Domain\Card;

use Carbon\CarbonImmutable;

/** Kesilmiş bir ekstrenin borçlandırılan ve ödenmeden kalan tutarı (kuruş). */
final readonly class StatementBalance
{
    public function __construct(
        public CarbonImmutable $closingOn,
        public CarbonImmutable $dueOn,
        public int $charged,
        public int $remaining,
    ) {}
}
