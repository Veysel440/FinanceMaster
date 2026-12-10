<?php

namespace App\Services\Export;

/** Dışa aktarılan tek işlem. Tutar işaretlidir: gider eksi, gelir artı (kuruş). */
final readonly class ExportRow
{
    public function __construct(
        public string $date,
        public string $type,
        public ?string $description,
        public ?string $category,
        public ?string $account,
        public int $amountMinor,
        public string $currency,
        public string $source,
    ) {}
}
