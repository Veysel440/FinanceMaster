<?php

namespace App\Domain\Budget;

use Carbon\CarbonImmutable;

/** Bir bütçe döneminin ilk ve son günü (ikisi de dahil). */
final readonly class BudgetPeriod
{
    /** @param  string  $month  Dönemin adı olan ay, "Y-m". */
    public function __construct(
        public string $month,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {}

    public function contains(CarbonImmutable $date): bool
    {
        return $date->betweenIncluded($this->start, $this->end);
    }

    /** Sonraki dönemin başlamasına kalan gün; $today dönemin içinde olmalı. */
    public function daysUntilNext(CarbonImmutable $today): int
    {
        return (int) $today->diffInDays($this->end) + 1;
    }
}
