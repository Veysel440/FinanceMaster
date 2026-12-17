<?php

namespace App\Domain\Budget;

/** Bütçeden kalan sonraki döneme nasıl geçer (ADR 0041). Kaydı olmayan kategori devretmez. */
enum RolloverMode: string
{
    /** Yalnızca artan geçer; aşım o dönemde kalır. */
    case Surplus = 'surplus';

    /** Artan eklenir, aşım düşülür. */
    case Both = 'both';
}
