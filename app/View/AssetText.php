<?php

namespace App\View;

use App\Domain\Market\MarketSymbol;
use App\Domain\Portfolio\Trade;
use App\Services\Portfolio\Asset;

/** Portföy miktar ve oranlarının metni. Tam sayı aritmetiği. */
final class AssetText
{
    /** "12,5 gr", "3 adet", "1.250 USD". Gizlilik modunda miktar da gizlenir: fiyat belliyken tutarı ele verir. */
    public static function quantity(int $scaled, MarketSymbol $symbol, string $locale, bool $masked = false): string
    {
        return ($masked ? '•••' : self::decimal($scaled, $locale)).' '.self::unit($symbol);
    }

    /** "Gram altın", "USD" ya da hissenin kodu. */
    public static function name(Asset $asset): string
    {
        return $asset->code !== '' ? $asset->code : __('rates.symbols.'.$asset->symbol);
    }

    /** "1.250,5 lot". */
    public static function lots(int $scaled, string $locale, bool $masked = false): string
    {
        return ($masked ? '•••' : self::decimal($scaled, $locale)).' '.__('stocks.unit');
    }

    public static function unit(MarketSymbol $symbol): string
    {
        return match (true) {
            $symbol->isCurrency() => strtoupper($symbol->value),
            $symbol->isCoin() => __('portfolio.unit.piece'),
            default => __('portfolio.unit.gram'),
        };
    }

    /** Sondaki sıfırlar yazılmaz. $grouped kapalıysa düzenleme formunun geri okuyacağı metin. */
    public static function decimal(int $scaled, string $locale, bool $grouped = true): string
    {
        [$point, $comma] = $locale === 'tr' ? [',', '.'] : ['.', ','];
        $whole = (string) intdiv($scaled, Trade::UNIT);
        $fraction = rtrim(str_pad((string) ($scaled % Trade::UNIT), 4, '0', STR_PAD_LEFT), '0');

        return ($grouped ? strrev(implode($comma, str_split(strrev($whole), 3))) : $whole).($fraction === '' ? '' : $point.$fraction);
    }

    /** Binde bir → "%12,3" / "12.3%"; kârda artı işaretiyle. */
    public static function percent(int $points, string $locale, bool $signed = true): string
    {
        $value = intdiv(abs($points), 10).($locale === 'tr' ? ',' : '.').abs($points) % 10;
        $sign = ! $signed || $points === 0 ? '' : ($points < 0 ? '-' : '+');

        return $sign.($locale === 'tr' ? '%'.$value : $value.'%');
    }
}
