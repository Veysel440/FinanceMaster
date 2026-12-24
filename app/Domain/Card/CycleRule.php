<?php

namespace App\Domain\Card;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Kartın belli bir günden itibaren geçerli ekstre ayarı (ADR 0073). */
final readonly class CycleRule
{
    public const MAX_STATEMENT_DAY = 31;

    public const MAX_DUE_DAYS = 31;

    public function __construct(
        public CarbonImmutable $from,
        public int $statementDay,
        public int $dueDays,
        public DueShift $shift = DueShift::None,
    ) {
        if ($statementDay < 1 || $statementDay > self::MAX_STATEMENT_DAY) {
            throw new InvalidArgumentException("Kesim günü 1–31 olmalı: {$statementDay}");
        }
        if ($dueDays < 1 || $dueDays > self::MAX_DUE_DAYS) {
            throw new InvalidArgumentException("Son ödeme süresi 1–31 gün olmalı: {$dueDays}");
        }
    }

    /** Kesim günü, $day'in ayında; ay kısaysa ayın son günü. */
    public function closingInMonthOf(CarbonImmutable $day): CarbonImmutable
    {
        return $day->setDay(min($this->statementDay, $day->daysInMonth))->startOfDay();
    }
}
