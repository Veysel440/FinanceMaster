<?php

namespace App\Domain\Card;

/** Son ödeme günü hafta sonuna ya da resmî tatile gelirse ne olur (ADR 0073). */
enum DueShift: string
{
    /** Gün değişmez. */
    case None = 'none';

    /** Sonraki ilk iş gününe kayar. */
    case After = 'after';
}
