<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Recurring\UpdateRecurringRuleRequest;

/** Düzenli işlem formu: API kuralları, yerel tutar yazımıyla. */
class UpdateRecurringForm extends UpdateRecurringRuleRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
