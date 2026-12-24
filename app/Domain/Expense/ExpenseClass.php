<?php

namespace App\Domain\Expense;

/**
 * Gider sınıfı (ADR 0058): zorunlu mu, tutarı sabit mi. Sınıf seçilmemiş gider
 * "sınıflandırılmamış" kalır; hesaplarda ayrı gösterilir, sıfır sayılmaz.
 */
enum ExpenseClass: string
{
    case MandatoryFixed = 'mandatory_fixed';
    case MandatoryVariable = 'mandatory_variable';
    case OptionalFixed = 'optional_fixed';
    case OptionalVariable = 'optional_variable';

    public const UNCLASSIFIED = 'unclassified';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isMandatory(): bool
    {
        return $this === self::MandatoryFixed || $this === self::MandatoryVariable;
    }

    public function isFixed(): bool
    {
        return $this === self::MandatoryFixed || $this === self::OptionalFixed;
    }
}
