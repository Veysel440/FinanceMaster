<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Transfer\StoreTransferRequest;

/** Transfer formu: API kuralları, yerel tutar yazımıyla. */
class StoreTransferForm extends StoreTransferRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount', 'to_amount'];
    }
}
