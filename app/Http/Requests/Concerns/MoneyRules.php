<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Para ve hesap alanları için ortak kurallar. Tutarlar en fazla iki ondalık
 * basamak alır: "10.005" yuvarlanmaz, reddedilir.
 */
trait MoneyRules
{
    /** Bir milyar; bigint alt birim sütunlarının çok altında, yazım hatalarını yakalar. */
    protected const MAX_AMOUNT = '999999999.99';

    /** @return list<string> */
    protected function positiveAmount(): array
    {
        return ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.self::MAX_AMOUNT];
    }

    /** @return list<string> Sıfır ya da pozitif (birikmiş tutar gibi). */
    protected function nonNegativeAmount(): array
    {
        return ['numeric', 'decimal:0,2', 'min:0', 'max:'.self::MAX_AMOUNT];
    }

    /** @return list<string> Negatif olabilir (kredi kartı borcuyla açılan hesap gibi). */
    protected function signedAmount(): array
    {
        return ['numeric', 'decimal:0,2', 'min:-'.self::MAX_AMOUNT, 'max:'.self::MAX_AMOUNT];
    }

    /** Kullanıcının kendi, arşivlenmemiş hesabı. */
    protected function ownActiveAccount(): Exists
    {
        return Rule::exists('accounts', 'id')
            ->where('user_id', $this->user()->id)
            ->whereNull('archived_at');
    }
}
