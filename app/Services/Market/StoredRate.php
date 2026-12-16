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
}
