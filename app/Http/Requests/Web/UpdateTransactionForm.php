<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Transaction\UpdateTransactionRequest;

/** İşlem düzeltme formu: API kuralları, yerel tutar yazımıyla. */
class UpdateTransactionForm extends UpdateTransactionRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
