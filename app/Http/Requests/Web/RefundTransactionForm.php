<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Transaction\RefundTransactionRequest;

/** İade formu: API kuralları, yerel tutar yazımıyla. */
class RefundTransactionForm extends RefundTransactionRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
