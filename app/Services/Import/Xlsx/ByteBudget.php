<?php

namespace App\Services\Import\Xlsx;

/** Bir parçanın açılan bayt sayacı; okuyucu ile ByteLimitFilter paylaşır (ADR 0030). */
final class ByteBudget
{
    public int $seen = 0;

    public bool $cut = false;

    public function __construct(public readonly int $limit) {}
}
