<?php

namespace App\Domain\Calendar;

use Carbon\CarbonImmutable;

/** Bankaların açık olduğu günler: hafta sonu ve TurkishHolidays tablosundaki günler dışında her gün. */
final class BusinessDays
{
    /** @var array<string, true>|null */
    private static ?array $religious = null;

    public static function isBusinessDay(CarbonImmutable $day): bool
    {
        return ! $day->isWeekend()
            && ! in_array($day->format('m-d'), TurkishHolidays::NATIONAL, true)
            && ! isset(self::religious()[$day->toDateString()]);
    }

    /** Gün iş günüyse kendisi, değilse sonraki ilk iş günü. */
    public static function onOrAfter(CarbonImmutable $day): CarbonImmutable
    {
        while (! self::isBusinessDay($day)) {
            $day = $day->addDay();
        }

        return $day;
    }

    /** @return array<string, true> */
    private static function religious(): array
    {
        if (self::$religious === null) {
            self::$religious = [];
            foreach ([[TurkishHolidays::RAMADAN, 3], [TurkishHolidays::SACRIFICE, 4]] as [$firstDays, $length]) {
                foreach ($firstDays as $first) {
                    for ($i = 0; $i < $length; $i++) {
                        self::$religious[CarbonImmutable::parse($first)->addDays($i)->toDateString()] = true;
                    }
                }
            }
        }

        return self::$religious;
    }
}
