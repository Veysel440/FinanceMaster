<?php

namespace App\View;

use App\Domain\Money\Currency;
use App\Domain\Money\IntegerMath;
use App\Domain\Money\Money;
use NumberFormatter;

/**
 * Alt birim tutarı (kuruş) dile uygun para metnine çevirir: "₺1.234,56",
 * "$1,234.56". Hesap kayan noktaya hiç girmez: tam kısım ICU ile gruplanır,
 * kuruş tam sayı aritmetiğiyle eklenir; para birimi simgesinin yeri ve
 * boşluğu ICU'nun o dil için ürettiği kalıptan alınır.
 *
 * Gizlilik modunda rakamlar "•••" olur; simge yerinde kalır. Rakamlar sayfaya
 * hiç yazılmaz (yalnızca görsel gizleme değil).
 */
final class MoneyFormatter
{
    /** @var array<string, array{prefix: string, suffix: string, group: NumberFormatter, decimal: string}> */
    private static array $cache = [];

    public static function format(int $minor, string $currency, string $locale, bool $masked = false, bool $absolute = false): string
    {
        $parts = self::parts($currency, $locale);
        $negative = $minor < 0 && ! $absolute;

        if ($masked) {
            return ($negative ? '-' : '').$parts['prefix'].'•••'.$parts['suffix'];
        }

        // intdiv/% ile tam ve kesir kısmı; intdiv sonucu hiçbir zaman PHP_INT_MIN
        // olmadığından abs() tam sayıda kalır (kayan noktaya dönmez).
        $units = intdiv($minor, 100);
        $cents = $minor % 100;
        $whole = (string) $parts['group']->format(abs($units));

        return ($negative ? '-' : '').$parts['prefix'].$whole.$parts['decimal'].str_pad((string) abs($cents), 2, '0', STR_PAD_LEFT).$parts['suffix'];
    }

    /**
     * Grafik ekseni için kısa tutar: "₺150 bin", "₺1,5 mn"; İngilizcede "₺150K",
     * "₺1.5M". Onda bire yuvarlanır; tutar yerine yazılmaz.
     */
    public static function compact(int $minor, string $currency, string $locale): string
    {
        $parts = self::parts($currency, $locale);
        $value = abs($minor);
        foreach ([100_000_000_000 => [' mr', 'B'], 100_000_000 => [' mn', 'M'], 100_000 => [' bin', 'K']] as $size => $unit) {
            if ($value >= $size) {
                $tenths = IntegerMath::mulDiv($value, 10, $size);
                $text = $parts['group']->format(intdiv($tenths, 10)).($tenths % 10 === 0 ? '' : $parts['decimal'].$tenths % 10).$unit[$locale === 'en' ? 1 : 0];

                return ($minor < 0 ? '-' : '').$parts['prefix'].$text.$parts['suffix'];
            }
        }

        return $minor % 100 === 0
            ? ($minor < 0 ? '-' : '').$parts['prefix'].intdiv($value, 100).$parts['suffix']
            : self::format($minor, $currency, $locale);
    }

    /** Tam sayı yüzde: Türkçede "%24", İngilizcede "24%"; işaret başta yazılır. */
    public static function percent(int $value, string $locale, bool $signed = false): string
    {
        $sign = $value < 0 ? '-' : ($signed && $value > 0 ? '+' : '');

        return $sign.($locale === 'en' ? abs($value).'%' : '%'.abs($value));
    }

    /** İki tutarın kuru, lira varsa lira cinsinden: "1 USD = 41,2500 TRY". */
    public static function rate(Money $from, Money $to, string $locale): string
    {
        [$base, $quote] = $from->currency === Currency::TRY ? [$to, $from] : [$from, $to];
        $scaled = IntegerMath::mulDiv($quote->minor, 10000, $base->minor);

        return "1 {$base->currency->value} = ".intdiv($scaled, 10000).self::parts($quote->currency->value, $locale)['decimal']
            .str_pad((string) ($scaled % 10000), 4, '0', STR_PAD_LEFT)." {$quote->currency->value}";
    }

    /** @return array{prefix: string, suffix: string, group: NumberFormatter, decimal: string} */
    private static function parts(string $currency, string $locale): array
    {
        $key = $locale.'|'.$currency;
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $icu = $locale === 'en' ? 'en_US' : 'tr_TR';
        $currencyFormat = new NumberFormatter($icu, NumberFormatter::CURRENCY);
        // Yalnızca kalıp için sabit sıfır biçimlenir; tutar değildir.
        $sample = (string) $currencyFormat->formatCurrency(0, $currency);
        preg_match('/^(\D*)[\d.,\s\x{00A0}\x{202F}]*?\d(?:.*\d)?(\D*)$/u', $sample, $m);

        $group = new NumberFormatter($icu, NumberFormatter::DECIMAL);
        $group->setAttribute(NumberFormatter::FRACTION_DIGITS, 0);

        return self::$cache[$key] = [
            'prefix' => $m[1] ?? '',
            'suffix' => $m[2] ?? '',
            'group' => $group,
            'decimal' => (string) $currencyFormat->getSymbol(NumberFormatter::MONETARY_SEPARATOR_SYMBOL),
        ];
    }
}
