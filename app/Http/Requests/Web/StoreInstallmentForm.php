<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Card\StoreInstallmentPlanRequest;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;

/** Taksitli alışveriş formu: API kuralları, yerel tutar yazımıyla. */
class StoreInstallmentForm extends StoreInstallmentPlanRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
