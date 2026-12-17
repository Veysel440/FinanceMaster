<?php

namespace Tests\Unit;

use App\Domain\Budget\BudgetPeriods;
use App\Services\Budget\PaydayDetector;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/** Bütçe dönemi ve maaş günü bulma algoritmaları (ADR 0039). */
class BudgetPeriodsTest extends TestCase
{
    private function range(BudgetPeriods $p, string $month): string
    {
        $period = $p->of($month);

        return $period->start->toDateString().'..'.$period->end->toDateString();
    }

    public function test_default_is_the_calendar_month(): void
    {
        $p = new BudgetPeriods;

        $this->assertTrue($p->isCalendar());
        $this->assertSame('2026-12-01..2026-12-31', $this->range($p, '2026-12'));
        $this->assertSame('2028-02-01..2028-02-29', $this->range($p, '2028-02'));
        $this->assertSame('2026-12', $p->monthOf('2026-12-31'));
    }

    /** @return array<string, array{0: int, 1: string, 2: string, 3: string}> */
    public static function rules(): array
    {
        return [
            '15 başladığı ayın adını taşır' => [15, 'none', '2026-12', '2026-12-15..2027-01-14'],
            '16 sonraki ayın adını taşır' => [16, 'none', '2026-12', '2026-11-16..2026-12-15'],
            '25' => [25, 'none', '2027-01', '2026-12-25..2027-01-24'],
            'ayın son günü' => [31, 'none', '2027-03', '2027-02-28..2027-03-30'],
            'artık yılda ayın son günü' => [31, 'none', '2028-03', '2028-02-29..2028-03-30'],
            '30, şubatta ayın sonuna çekilir' => [30, 'none', '2027-03', '2027-02-28..2027-03-29'],
            // 15 Ağustos 2026 cumartesi, 15 Kasım 2026 pazar.
            'cumartesi öne' => [15, 'before', '2026-08', '2026-08-14..2026-09-14'],
            'cumartesi sonraya' => [15, 'after', '2026-08', '2026-08-17..2026-09-14'],
            'pazar öne' => [15, 'before', '2026-11', '2026-11-13..2026-12-14'],
            // 15 Temmuz 2026 çarşamba ve resmî tatil.
            'resmî tatil öne' => [15, 'before', '2026-07', '2026-07-14..2026-08-13'],
            // 1 Ocak 2027 cuma: tatil + hafta sonu art arda.
            'yılbaşı sonraya' => [1, 'after', '2027-01', '2027-01-04..2027-01-31'],
            'yılbaşı önceki yıla' => [1, 'before', '2027-01', '2026-12-31..2027-01-31'],
        ];
    }

    #[DataProvider('rules')]
    public function test_rule(int $day, string $shift, string $month, string $expected): void
    {
        $this->assertSame($expected, $this->range(new BudgetPeriods($day, $shift), $month));
    }

    /**
     * Her kural ve rastgele elle kaydırmalarla: her gün tam bir dönemdedir,
     * dönemler boşluksuz ve sıralıdır, monthOf kaba aramayla aynıdır.
     */
    public function test_every_day_belongs_to_exactly_one_period(): void
    {
        $random = new Randomizer(new Mt19937(39));
        foreach (BudgetPeriods::SHIFTS as $shift) {
            for ($day = 1; $day <= 31; $day++) {
                $moved = [];
                $plain = new BudgetPeriods($day, $shift);
                for ($m = CarbonImmutable::parse('2027-12-01'); $m->format('Y-m') <= '2028-12'; $m = $m->addMonth()) {
                    if ($random->getInt(0, 1) === 1) {
                        // Uçlar özellikle: zıt yönlü komşu kaydırmalar sırayı bozmamalı.
                        $moved[$m->format('Y-m')] = $plain->moveRange($m->format('Y-m'))[$random->getInt(0, 1)];
                    }
                }
                $p = new BudgetPeriods($day, $shift, $moved);

                $previousEnd = null;
                for ($m = CarbonImmutable::parse('2027-10-01'); $m->format('Y-m') <= '2029-02'; $m = $m->addMonth()) {
                    $period = $p->of($m->format('Y-m'));
                    $this->assertTrue($period->start->lte($period->end));
                    if ($previousEnd !== null) {
                        $this->assertTrue($previousEnd->addDay()->equalTo($period->start), "{$day}/{$shift}");
                    }
                    for ($d = $period->start; $d->lte($period->end); $d = $d->addDay()) {
                        if ($p->monthOf($d->toDateString()) !== $period->month) {
                            $this->fail("{$day}/{$shift} {$d->toDateString()}: {$p->monthOf($d->toDateString())} ≠ {$period->month}");
                        }
                    }
                    $previousEnd = $period->end;
                }
            }
        }
    }

    public function test_invalid_rules_are_refused(): void
    {
        foreach ([[0, 'none'], [32, 'none'], [1, 'x']] as [$day, $shift]) {
            try {
                new BudgetPeriods($day, $shift);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);

                continue;
            }
            $this->fail('Geçersiz kural kabul edildi.');
        }
    }

    public function test_last_representable_month_does_not_crash(): void
    {
        foreach ([1, 15, 25, 31] as $day) {
            foreach (BudgetPeriods::SHIFTS as $shift) {
                $this->assertSame('9999-12', (new BudgetPeriods($day, $shift))->of('9999-12')->month);
            }
        }
    }

    /** @return array<string, array{0: list<string>, 1: array{int, string}|null}> */
    public static function paydays(): array
    {
        return [
            'hep 15' => [['2026-09-15', '2026-10-15', '2026-11-15', '2026-12-15'], [15, 'none']],
            'hafta sonu önceki iş günü' => [['2026-08-14', '2026-09-15', '2026-10-15', '2026-11-13', '2026-12-15'], [15, 'before']],
            'hafta sonu sonraki iş günü' => [['2026-08-17', '2026-09-15', '2026-10-15', '2026-11-16'], [15, 'after']],
            'ayın son günü' => [['2026-09-30', '2026-10-31', '2026-11-30'], [31, 'none']],
            'ayın son iş günü' => [['2026-08-31', '2026-09-30', '2026-10-30', '2026-11-30'], [31, 'before']],
            // Tek sapma kabul edilir (bayramda erken yatan maaş).
            'bir ay sapma' => [['2026-07-25', '2026-08-25', '2026-09-20', '2026-10-25', '2026-11-25'], [25, 'none']],
            // Eşik dörtte üçtür: 3/4 yeter, 3/5 yetmez.
            'dörtte üç uyum yeter' => [['2026-09-15', '2026-10-07', '2026-11-15', '2026-12-15'], [15, 'none']],
            'beşte üç uyum yetmez' => [['2026-08-15', '2026-09-07', '2026-10-21', '2026-11-15', '2026-12-15'], null],
            'yalnız şubat sonu ayın son gününü ele verir' => [['2026-12-31', '2027-01-31', '2027-02-28'], [31, 'none']],
            'iki kayıt yetmez' => [['2026-11-15', '2026-12-15'], null],
            'düzensiz gelir' => [['2026-08-03', '2026-09-21', '2026-10-09', '2026-11-27'], null],
            'iş değişti, son ödeme uymuyor' => [['2026-08-05', '2026-09-05', '2026-10-05', '2026-11-05', '2026-12-18'], null],
            'boş' => [[], null],
        ];
    }

    /**
     * @param  list<string>  $dates
     * @param  array{int, string}|null  $expected
     */
    #[DataProvider('paydays')]
    public function test_payday_is_found(array $dates, ?array $expected): void
    {
        $rule = PaydayDetector::fit($dates);

        $this->assertSame($expected, $rule === null ? null : [$rule['day'], $rule['shift']]);
    }
}
