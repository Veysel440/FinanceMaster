<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Account\StoreAccountRequest;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;

/** Hesap açma formu: API kuralları, yerel tutar yazımıyla ("1.250,00"). */
class StoreAccountForm extends StoreAccountRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['opening_balance', 'credit_limit'];
    }
}
