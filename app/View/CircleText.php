<?php

namespace App\View;

use App\Domain\Portfolio\Trade;
use App\Models\SavingsCircle;

/** Günde toplanan miktarın metni: "₺5.000,00", "2,5 gr altın", "3 çeyrek". */
final class CircleText
{
    public static function amount(int $scaled, SavingsCircle $circle, string $locale, bool $masked = false): string
    {
        if ($circle->symbol()?->isCurrency() ?? true) {
            return MoneyFormatter::format(intdiv($scaled, intdiv(Trade::UNIT, 100)), strtoupper($circle->asset), $locale, $masked);
        }

        return __('circle.unit.'.$circle->asset, ['count' => $masked ? '•••' : AssetText::decimal($scaled, $locale)]);
    }
}
