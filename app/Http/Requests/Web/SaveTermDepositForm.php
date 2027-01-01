<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesDepositFields;
use App\Http\Requests\Deposit\SaveTermDepositRequest;

/** Vadeli hesap formu: API kuralları, yerel yazımla. */
class SaveTermDepositForm extends SaveTermDepositRequest
{
    use NormalizesDepositFields;

    protected function prepareForValidation(): void
    {
        $this->normalizeDepositFields();
    }
}
