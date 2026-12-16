<?php

namespace App\Services\Reconciliation;

/** Farkı tek başına tam olarak açıklayan bir olasılık. */
final readonly class Suggestion
{
    public function __construct(
        /** later | still_pending | duplicate | pending | sign | digits */
        public string $kind,
        /** @var non-empty-list<Movement> */
        public array $movements,
        /** digits: doğru olabilecek tutar (artı). later: bankanın gördüğü son gün. */
        public int|string|null $detail = null,
    ) {}

    /** Hareket bankaya yansımamış sayılınca fark kapanır. */
    public function isPending(): bool
    {
        return in_array($this->kind, ['later', 'still_pending', 'pending'], true);
    }
}
