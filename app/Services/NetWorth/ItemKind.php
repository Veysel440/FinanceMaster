<?php

namespace App\Services\NetWorth;

/** Hesaplarda görünmeyen varlık ve borç türleri. */
enum ItemKind: string
{
    case Home = 'home';
    case Vehicle = 'vehicle';
    case Investment = 'investment';
    case OtherAsset = 'other_asset';
    case Loan = 'loan';
    case OtherDebt = 'other_debt';

    public function isDebt(): bool
    {
        return $this === self::Loan || $this === self::OtherDebt;
    }
}
