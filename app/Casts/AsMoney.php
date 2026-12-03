<?php

namespace App\Casts;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Sanal bir para alanını iki sütuna eşler: alt birim tutar + para birimi.
 *
 *   'amount' => AsMoney::class.':amount_minor'
 *
 * Okurken Money döner. Yazarken Money (tutar ve para birimi) ya da ondalık
 * tutar ("150.50", 150.5) kabul eder; ondalık tutarda para birimi sütununa
 * dokunulmaz. Desteklenen tüm para birimleri iki basamaklı olduğu için
 * alt birime çevirmek para birimini bilmeyi gerektirmez.
 *
 * @implements CastsAttributes<Money|null, Money|int|float|string|null>
 */
class AsMoney implements CastsAttributes
{
    public function __construct(
        private string $minorColumn,
        private string $currencyColumn = 'currency',
    ) {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        $minor = $attributes[$this->minorColumn] ?? null;
        $currency = $attributes[$this->currencyColumn] ?? null;

        if ($minor === null || $currency === null) {
            return null;
        }

        return Money::ofMinor((int) $minor, Currency::from($currency));
    }

    /** @return array<string, int|string|null> */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [$this->minorColumn => null];
        }

        if ($value instanceof Money) {
            return [$this->minorColumn => $value->minor, $this->currencyColumn => $value->currency->value];
        }

        return [$this->minorColumn => Money::parseMinor($value)];
    }
}
