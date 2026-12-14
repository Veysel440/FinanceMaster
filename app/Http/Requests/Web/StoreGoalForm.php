<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Goal\StoreGoalRequest;

/** Hedef formu: API kuralları, yerel tutar yazımıyla. */
class StoreGoalForm extends StoreGoalRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['target_amount', 'current_amount'];
    }
}
