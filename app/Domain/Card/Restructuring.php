<?php

namespace App\Domain\Card;

/**
 * Kart borcunun yapılandırılması (ADR 0084): BDDK kararı 11619, 17.12.2026. Borç, bekleyen
 * taksitleriyle birlikte eşit taksitlere bölünür; kalana her ay faiz ve vergi işler.
 */
final readonly class Restructuring
{
    /** Karar bankadan talebi üç ayla sınırlar. */
    public const LAST_DAY = '2027-03-17';

    public const TERMS = [12, 24, 36, 48];

    /** Azami aylık akdi faiz: TCMB'nin Aralık 2026 referans oranı, %2,94. */
    public const RATE = 294;

    private const SCALE = 40;

    private function __construct(
        public int $installment,
        /** Borcun üstüne ödenen faiz ve vergi. */
        public int $extra,
    ) {}

    /** @param  int  $months  En az 1. */
    public static function of(int $debt, int $months): self
    {
        // taksit = borç × i / (1 − (1 + i)^−n), kuruşa yukarı; son taksit yuvarlama kadar farklı olabilir.
        $rate = bcdiv((string) (self::RATE * (100 + CardRules::TAX_PERCENT)), '1000000', self::SCALE);
        $discount = bcsub('1', bcdiv('1', bcpow(bcadd('1', $rate, self::SCALE), (string) $months, self::SCALE), self::SCALE), self::SCALE);
        $installment = (int) bcceil(bcdiv(bcmul((string) $debt, $rate, self::SCALE), $discount, self::SCALE));

        $extra = 0;
        for ($left = $debt, $month = 0; $month < $months && $left > 0; $month++) {
            $interest = CardRules::interest($left, self::RATE);
            $extra += $interest;
            $left = max(0, $left + $interest - $installment);
        }

        return new self($installment, $extra);
    }
}
