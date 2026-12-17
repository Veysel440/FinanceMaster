<?php

namespace App\Domain\Budget;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Maaş gününden maaş gününe bütçe dönemleri (ADR 0039).
 *
 * Her takvim ayının tam bir dönemi vardır ve dönemler boşluksuz dizilir: bir
 * dönem, sonrakinin başlangıcından bir gün önce biter. Yalnızca başlangıçlar
 * hesaplanır; bu yüzden hiçbir gün iki döneme girmez ya da açıkta kalmaz.
 *
 * - Ad: başlangıç günü 1–15 ise dönem başladığı ayın, 16–31 ise sonraki ayın
 *   adını taşır (günlerin çoğu o aydadır). 25 Kasım – 24 Aralık "Aralık"tır.
 * - Kısa ayda gün ayın sonuna çekilir: 31 her zaman ayın son günüdür.
 * - Hafta sonu ve sabit tarihli resmî tatil, seçime göre önceki ya da sonraki
 *   iş gününe kayar. Bayram tatilleri her yıl ilanla değiştiği için tahmin
 *   edilmez; o dönemin başlangıcı elle kaydırılır ($moved).
 * - Elle kaydırma en çok MAX_MOVE gündür. İki kural günü arası en az 28 gün
 *   olduğundan zıt yönlü iki kaydırmada bile sıra bozulamaz.
 *
 * Aylar tek bir tam sayıyla (yıl × 12 + ay) sayılır; başlangıçlar bir kez
 * hesaplanıp saklanır. Bir günün dönemi en çok üç karşılaştırmayla bulunur.
 */
final class BudgetPeriods
{
    public const SHIFTS = ['none', 'before', 'after'];

    public const MAX_MOVE = 10;

    /** Dönemin, başladığı ayın adını taşıdığı son gün. */
    private const SAME_MONTH_UNTIL = 15;

    /** Her yıl aynı güne gelen resmî tatiller (2429 sayılı Kanun). */
    private const HOLIDAYS = ['01-01', '04-23', '05-01', '05-19', '07-15', '08-30', '10-29'];

    /** @var array<int, string> Ay sırası → başlangıç. */
    private array $starts = [];

    /** @param  array<string, string>  $moved  Elle kaydırılan başlangıçlar: "Y-m" → "Y-m-d". */
    public function __construct(
        public readonly int $day = 1,
        public readonly string $shift = 'none',
        private readonly array $moved = [],
    ) {
        if ($day < 1 || $day > 31) {
            throw new InvalidArgumentException("Dönem başlangıcı 1–31 olmalı: {$day}");
        }
        if (! in_array($shift, self::SHIFTS, true)) {
            throw new InvalidArgumentException("Bilinmeyen kaydırma: {$shift}");
        }
    }

    /** Dönemler takvim aylarıyla aynı mı? */
    public function isCalendar(): bool
    {
        return $this->day === 1 && $this->shift === 'none' && $this->moved === [];
    }

    /** @param  string  $month  "Y-m" ya da o ayın bir günü "Y-m-d". */
    public function of(string $month): BudgetPeriod
    {
        $index = self::index($month);

        return new BudgetPeriod(
            self::label($index),
            self::carbon($this->startAt($index)),
            self::carbon($this->startAt($index + 1))->subDay(),
        );
    }

    /** Günün içinde bulunduğu dönemin adı, "Y-m". */
    public function monthOf(string $date): string
    {
        $date = substr($date, 0, 10);
        $index = self::index($date);
        if ($this->isCalendar()) {
            return self::label($index);
        }
        // Bir ayın günleri yalnızca önceki, kendi ya da sonraki ayın döneminde olabilir.
        for ($i = $index + 1; $i >= $index; $i--) {
            if ($this->startAt($i) <= $date) {
                return self::label($i);
            }
        }

        return self::label($index - 1);
    }

    public function containing(CarbonImmutable $date): BudgetPeriod
    {
        return $this->of($this->monthOf($date->toDateString()));
    }

    public function startOf(string $month): string
    {
        return $this->startAt(self::index($month));
    }

    /** Elle kaydırma sayılmadan, kuralın verdiği başlangıç. */
    public function ruleStartOf(string $month): string
    {
        return $this->ruleAt(self::index($month));
    }

    public function isMoved(string $month): bool
    {
        return isset($this->moved[substr($month, 0, 7)]);
    }

    /**
     * Elle kaydırmada seçilebilecek ilk ve son gün.
     *
     * @return array{0: string, 1: string}
     */
    public function moveRange(string $month): array
    {
        $nominal = $this->nominalAt(self::index($month));

        return [self::addDays($nominal, -self::MAX_MOVE), self::addDays($nominal, self::MAX_MOVE)];
    }

    private function startAt(int $index): string
    {
        return $this->starts[$index] ??= $this->moved[self::label($index)] ?? $this->ruleAt($index);
    }

    private function ruleAt(int $index): string
    {
        $date = $this->nominalAt($index);
        if ($this->shift === 'none') {
            return $date;
        }
        $step = $this->shift === 'before' ? -1 : 1;
        while (self::isDayOff($date)) {
            $date = self::addDays($date, $step);
        }

        return $date;
    }

    private function nominalAt(int $index): string
    {
        $in = $this->day <= self::SAME_MONTH_UNTIL ? $index : $index - 1;
        $year = intdiv($in, 12);
        $month = $in % 12 + 1;
        if ($year > 9999) {
            // Tarih türlerinin son günü; dört haneli yıl metin kıyasını da korur.
            return '9999-12-31';
        }

        return sprintf('%04d-%02d-%02d', $year, $month, min($this->day, self::daysIn($year, $month)));
    }

    private static function isDayOff(string $date): bool
    {
        return in_array(substr($date, 5), self::HOLIDAYS, true) || (int) self::native($date)->format('N') >= 6;
    }

    private static function daysIn(int $year, int $month): int
    {
        return match ($month) {
            2 => ($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0 ? 29 : 28,
            4, 6, 9, 11 => 30,
            default => 31,
        };
    }

    private static function index(string $month): int
    {
        return (int) substr($month, 0, 4) * 12 + (int) substr($month, 5, 2) - 1;
    }

    private static function label(int $index): string
    {
        return sprintf('%04d-%02d', intdiv($index, 12), $index % 12 + 1);
    }

    private static function addDays(string $date, int $days): string
    {
        return self::native($date)->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    private static function native(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }

    /** İş takvimi gibi uygulama diliminde gece yarısı (BusinessDate ile karşılaştırılır). */
    private static function carbon(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, (string) config('app.timezone', 'UTC'));
    }
}
