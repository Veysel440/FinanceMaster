<?php

namespace App\View;

use App\Models\SavingsCircle;

/** Günde toplanan miktarın metni: "₺5.000,00", "2,5 gr altın", "3 çeyrek". */
final class CircleText
{
    public static function amount(int $scaled, SavingsCircle $circle, string $locale, bool $masked = false): string
    {
        if ($circle->currency() !== null) {
            return MoneyFormatter::format(SavingsCircle::minor($scaled), $circle->currency(), $locale, $masked);
        }

        return __('circle.unit.'.$circle->asset, ['count' => $masked ? '•••' : AssetText::decimal($scaled, $locale)]);
    }
}
