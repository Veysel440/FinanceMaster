<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Transaction\StoreTransactionRequest;

/** İşlem formu: API kuralları, yerel tutar yazımıyla ("1.234,56"). */
class StoreTransactionForm extends StoreTransactionRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
