<?php

namespace App\Domain\Pension;

use App\Domain\Money\IntegerMath;
use App\Domain\Salary\Payroll;
use Carbon\CarbonImmutable;

/**
 * Bireysel emeklilikte devlet katkısı, hak ediş ve çıkış vergisi (ADR 0102).
 * Tutarlar kuruş, oranlar yüzdedir. Tam sayıyla hesaplanır.
 */
final class PensionRules
{
    /** TL katkı payına devlet katkısı (10811 sayılı Karar, RG 7.1.2026). */
    public const STATE_RATE = 20;

    /** Sözleşmede geçen yıl => devlet katkısından hak edilen pay (4632 Ek m. 1). */
    private const VESTING = [10 => 60, 6 => 35, 3 => 15];

    /** Emeklilikte bütün devlet katkısı hak edilir, getiriden en düşük oranla vergi kesilir. */
    public const RETIRED = ['vested' => 100, 'tax' => 5];

    /** @return array{vested: int, tax: int} Emekli olmadan ayrılanın o günkü oranları. */
    public static function rates(CarbonImmutable $started, CarbonImmutable $day): array
    {
        $vested = 0;
        foreach (self::VESTING as $years => $rate) {
            if ($started->addYearsNoOverflow($years)->lte($day)) {
                $vested = $rate;
                break;
            }
        }

        return ['vested' => $vested, 'tax' => $started->addYearsNoOverflow(10)->lte($day) ? 10 : 15];
    }

    /** @return array{on: CarbonImmutable, vested: int}|null Hak ediş oranının artacağı ilk gün. */
    public static function nextStep(CarbonImmutable $started, CarbonImmutable $day): ?array
    {
        foreach (array_reverse(self::VESTING, true) as $years => $rate) {
            if (($on = $started->addYearsNoOverflow($years))->gt($day)) {
                return ['on' => $on, 'vested' => $rate];
            }
        }

        return null;
    }

    /**
     * Ele geçecek tutar. Vergi yalnızca getiriden kesilir: birikim ile hak edilen devlet katkısından,
     * ödenen katkı payı ile devlet katkısının hak edilen anaparası düşülür (GVK m. 75).
     *
     * @param  array{vested: int, tax: int}  $rates
     * @return array{vested: int, lost: int, tax: int, net: int}
     */
    public static function payout(int $paid, int $savings, int $statePaid, int $stateValue, array $rates): array
    {
        $vested = IntegerMath::mulDiv($stateValue, $rates['vested'], 100);
        $gain = max(0, $savings + $vested - $paid - IntegerMath::mulDiv($statePaid, $rates['vested'], 100));
        $tax = IntegerMath::mulDiv($gain, $rates['tax'], 100);

        return ['vested' => $vested, 'lost' => $stateValue - $vested, 'tax' => $tax, 'net' => $savings + $vested - $tax];
    }

    /**
     * Bir yılda beklenen devlet katkısı; yıllık brüt asgari ücret toplamını aşan katkı payına o yıl verilmez.
     *
     * @return array{state: int, cap: int|null, over: int} Yılın asgari ücreti girilmemişse sınır bilinmez.
     */
    public static function yearly(int $contributions, int $year): array
    {
        $rules = Payroll::rules($year);
        $cap = $rules === null ? null : $rules['minimum'] * 12;
        $counted = $cap === null ? $contributions : min($contributions, $cap);

        return ['state' => IntegerMath::mulDiv($counted, self::STATE_RATE, 100), 'cap' => $cap, 'over' => $contributions - $counted];
    }
}
