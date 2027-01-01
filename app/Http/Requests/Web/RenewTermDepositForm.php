<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesDepositFields;
use App\Http\Requests\Deposit\RenewTermDepositRequest;
use App\Http\Support\AmountInput;

/** Yenileme formu: API kuralları, yerel yazımla. */
class RenewTermDepositForm extends RenewTermDepositRequest
{
    use NormalizesDepositFields;

    protected function prepareForValidation(): void
    {
        $this->normalizeDepositFields();
        $this->merge(['received' => AmountInput::normalize($this->input('received'))]);
    }
}
