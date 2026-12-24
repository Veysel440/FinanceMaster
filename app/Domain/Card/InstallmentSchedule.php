<?php

namespace App\Domain\Card;

use App\Domain\Money\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Taksitli alışverişin takvimi ve tutarları.
 *
 * - Tutar kuruşu kuruşuna bölünür; bölünemeyen kuruşlar bankalardaki gibi
 *   ilk taksite eklenir. Taksitlerin toplamı her zaman alışveriş tutarıdır.
 * - 1. taksit alışveriş günü yazılır. Sonrakiler, alışverişin girdiği
 *   ekstreden (anchor) birer ay sonraki kesim günlerinde yazılır; böylece
 *   her taksit bir sonraki ekstreye düşer. Kesim günü bilinmiyorsa taksitler
 *   alışveriş gününün aylık yıldönümlerindedir (31'i ay sonuna sabitlenir).
 */
final readonly class InstallmentSchedule
{
    public const MIN_COUNT = 2;

    public const MAX_COUNT = 36;

    public function __construct(
        public Money $total,
        public int $count,
        public CarbonImmutable $purchaseDate,
        public ?CarbonImmutable $anchor,
        /** Kartın kesim günü; kısa ayda kesilen ekstrenin taksitleri sonraki aylarda bu güne döner. */
        public ?int $anchorDay = null,
    ) {
        if ($count < self::MIN_COUNT || $count > self::MAX_COUNT) {
            throw new InvalidArgumentException("Taksit sayısı 2–36 olmalı: {$count}");
        }
        if (! $total->isPositive()) {
            throw new InvalidArgumentException('Taksitli tutar pozitif olmalı.');
        }
        if ($total->minor < $count) {
            throw new InvalidArgumentException('Tutar taksit sayısından az kuruş olamaz.');
        }
    }

    /** $index. taksit (1'den başlar). */
    public function amount(int $index): Money
    {
        $this->assertIndex($index);
        $base = intdiv($this->total->minor, $this->count);
        $remainder = $this->total->minor - $base * $this->count;

        return Money::ofMinor($index === 1 ? $base + $remainder : $base, $this->total->currency);
    }

    /** $index. taksitin yazılacağı gün. */
    public function date(int $index): CarbonImmutable
    {
        $this->assertIndex($index);
        $purchase = $this->purchaseDate->startOfDay();

        if ($index === 1) {
            return $purchase;
        }

        if ($this->anchor === null) {
            return $purchase->addMonthsNoOverflow($index - 1);
        }
        $month = $this->anchor->startOfMonth()->addMonths($index - 1);

        return $month->setDay(min($this->anchorDay ?? $this->anchor->day, $month->daysInMonth));
    }

    /**
     * $from (dahil) sonraki taksitlerin toplamı; ödenmemiş kalan borç.
     * Kapalı biçim: taban taksit × kalan sayı, artan kuruş yalnızca 1. taksitte.
     */
    public function remainingFrom(int $from): Money
    {
        $from = max(1, $from);
        if ($from > $this->count) {
            return Money::zero($this->total->currency);
        }
        $base = intdiv($this->total->minor, $this->count);
        $remainder = $this->total->minor - $base * $this->count;

        return Money::ofMinor($base * ($this->count - $from + 1) + ($from === 1 ? $remainder : 0), $this->total->currency);
    }

    private function assertIndex(int $index): void
    {
        if ($index < 1 || $index > $this->count) {
            throw new InvalidArgumentException("Geçersiz taksit: {$index}/{$this->count}");
        }
    }
}
