<?php

namespace App\Http\Requests\Concerns;

use App\Http\Support\AmountInput;
use App\Http\Support\DecimalInput;

/** Vadeli hesap formlarının yerel yazımını ("100.000", "%42,5") API'nin beklediği biçime çevirir. */
trait NormalizesDepositFields
{
    protected function normalizeDepositFields(): void
    {
        $this->merge(['principal' => AmountInput::normalize($this->input('principal')), 'account_id' => $this->input('account_id')]);
        foreach (['rate', 'tax_rate'] as $field) {
            $value = $this->input($field);
            $this->merge([$field => DecimalInput::normalize(is_string($value) ? trim($value, "% \t") : $value, app()->getLocale())]);
        }
    }
}
