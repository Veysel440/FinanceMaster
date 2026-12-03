<?php

namespace App\Domain\Money;

/**
 * Desteklenen para birimleri. Hepsi iki ondalık basamaklıdır; tutarlar
 * veritabanında en küçük birim (kuruş, cent) cinsinden tam sayı tutulur.
 */
enum Currency: string
{
    case TRY = 'TRY';
    case USD = 'USD';
    case EUR = 'EUR';

    /** Bir ana birimde kaç alt birim var (TRY: 100 kuruş). */
    public function minorPerUnit(): int
    {
        return 100;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
