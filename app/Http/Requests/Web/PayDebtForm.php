<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Debt\PayDebtRequest;

/** Geri ödeme formu: API kuralları, yerel tutar yazımıyla. */
class PayDebtForm extends PayDebtRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
