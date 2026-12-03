<?php

namespace App\Domain\Money;

use DomainException;

/** Farklı para birimindeki iki tutar kur bilinmeden toplanamaz ya da karşılaştırılamaz. */
final class CurrencyMismatch extends DomainException
{
    public static function between(Currency $a, Currency $b): self
    {
        return new self("{$a->value} ile {$b->value} tutarları birlikte hesaplanamaz.");
    }
}
