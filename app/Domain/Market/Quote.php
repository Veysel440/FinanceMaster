<?php

namespace App\Domain\Market;

use Carbon\CarbonImmutable;

/**
 * Bir kaynağın verdiği tek fiyat. Alış ve satış TL'nin on binde biri (51,3161
 * TL = 513161), günlük değişim yüzdenin yüzde biri (%-1,54 = -154) cinsinden
 * tam sayıdır.
 */
final readonly class Quote
{
    public function __construct(
        public MarketSymbol $symbol,
        public int $buy,
        public int $sell,
        public ?int $change,
        public string $source,
        public CarbonImmutable $quotedAt,
    ) {}

    /** Kendi içinde tutarlı mı: pozitif, satış alıştan düşük değil, makas %15'i aşmıyor. */
    public function isSane(CarbonImmutable $now): bool
    {
        return $this->buy > 0
            && $this->sell >= $this->buy
            && $this->sell * 100 <= $this->buy * 115
            && ($this->change === null || abs($this->change) <= 10_000)
            && $this->quotedAt->lessThanOrEqualTo($now->addMinutes(10));
    }
}
