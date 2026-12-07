<?php

namespace App\Domain\Card;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Kredi kartının ekstre döngüsü: her ay aynı gün hesap kesilir, son ödeme
 * kesimden belirli gün sonradır.
 *
 * Kesim günü 1–28 ile sınırlıdır; böylece her ay vardır ve ay eklerken
 * taşma ya da kayma olmaz (31 Ocak + 1 ay sorunu yaşanmaz).
 *
 * Bir harcama, tarihi kesim günü dahil o güne kadar olan ekstreye girer:
 * kesim 15'i ise 15 Mart'taki harcama 15 Mart ekstresinde, 16 Mart'taki
 * 15 Nisan ekstresindedir.
 */
final readonly class StatementCycle
{
    public const MAX_STATEMENT_DAY = 28;

    public function __construct(
        public int $statementDay,
        public int $paymentDueDays,
    ) {
        if ($statementDay < 1 || $statementDay > self::MAX_STATEMENT_DAY) {
            throw new InvalidArgumentException("Kesim günü 1–28 olmalı: {$statementDay}");
        }
        if ($paymentDueDays < 1 || $paymentDueDays > 31) {
            throw new InvalidArgumentException("Son ödeme süresi 1–31 gün olmalı: {$paymentDueDays}");
        }
    }

    /** $date tarihindeki harcamanın gireceği ekstrenin kesim tarihi. */
    public function closingFor(CarbonImmutable $date): CarbonImmutable
    {
        $date = $date->startOfDay();
        $month = $date->day <= $this->statementDay ? $date->startOfMonth() : $date->startOfMonth()->addMonth();

        return $month->setDay($this->statementDay);
    }

    /** $today itibarıyla kesilmiş son ekstrenin tarihi (bugün kesim günüyse bir öncekisi). */
    public function lastClosing(CarbonImmutable $today): CarbonImmutable
    {
        return $this->closingFor($today)->subMonth();
    }

    public function dueFor(CarbonImmutable $closing): CarbonImmutable
    {
        return $closing->addDays($this->paymentDueDays);
    }

    /** Kesim tarihi $closing olan dönemin ilk günü. */
    public function periodStart(CarbonImmutable $closing): CarbonImmutable
    {
        return $closing->subMonth()->addDay();
    }
}
