<?php

namespace App\Domain\Portfolio;

use RuntimeException;

/** Satılan miktar o gün eldekinden çok. */
final class Oversold extends RuntimeException
{
    public function __construct(public readonly Trade $trade, public readonly int $held)
    {
        parent::__construct('Eldekinden fazla satış.');
    }
}
