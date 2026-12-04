<?php

namespace App\Http\Resources\Planning;

use App\Domain\Money\Currency;
use App\Domain\Money\Money as MoneyValue;

/** Alt birim tutarı yanıttaki ondalık metne çevirir ("1250.50"). */
final class Money
{
    public static function decimal(int $minor, string $currency): string
    {
        return MoneyValue::ofMinor($minor, Currency::from($currency))->toDecimal();
    }
}
