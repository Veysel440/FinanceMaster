<?php

namespace App\Http\Requests\Concerns;

use App\Http\Support\AmountInput;

/**
 * Web formlarında yazılan tutarları ("1.234,56") doğrulamadan önce API'nin
 * beklediği biçime çevirir. API istekleri bu özelliği kullanmaz; JSON'da
 * tutar zaten noktalı ondalıktır.
 *
 * Kullanan sınıf korumalı `localAmountFields()` ile alan adlarını verir.
 */
trait NormalizesLocalAmounts
{
    /** @return list<string> */
    abstract protected function localAmountFields(): array;

    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach ($this->localAmountFields() as $field) {
            if ($this->has($field)) {
                $normalized[$field] = AmountInput::normalize($this->input($field));
            }
        }
        $this->merge($normalized);
    }
}
