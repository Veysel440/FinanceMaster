<?php

namespace App\Services\Market;

use Carbon\CarbonImmutable;

/** Saklanan son fiyat. Birimler Quote ile aynıdır. */
final readonly class StoredRate
{
    public function __construct(
        public string $symbol,
        public int $buy,
        public int $sell,
        public ?int $change,
        public string $source,
        /** Kaynağın fiyata verdiği saat. */
        public CarbonImmutable $quotedAt,
        /** Kaynaktan en son başarıyla alındığı an. */
        public CarbonImmutable $fetchedAt,
    ) {}

    /** Kaynaktan yenilenemiyor mu? */
    public function isStale(): bool
    {
        // Yedek kaynak zaten fallback_minutes aralıkla sorulur; o aralık gecikme sayılmaz.
        $minutes = (int) config('market.stale_minutes') + ($this->source === TcmbClient::SOURCE ? (int) config('market.fallback_minutes') : 0);

        return $this->fetchedAt->lessThan(CarbonImmutable::now()->subMinutes($minutes));
    }
}
