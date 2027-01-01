<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Deposit\CloseTermDepositRequest;

/** Kapatma formu: API kuralları, yerel tutar yazımıyla. */
class CloseTermDepositForm extends CloseTermDepositRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['received'];
    }
}
