<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Account\UpdateAccountRequest;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;

/** Hesap düzenleme formu: API kuralları, yerel tutar yazımıyla. */
class UpdateAccountForm extends UpdateAccountRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['opening_balance', 'credit_limit'];
    }
}
