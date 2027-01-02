<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Salary\SaveSalaryEntryRequest;
use App\Http\Support\AmountInput;

/** Maaş formu: API kuralları, yerel yazımla. */
class SaveSalaryEntryForm extends SaveSalaryEntryRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['gross' => AmountInput::normalize($this->input('gross'))]);
    }
}
