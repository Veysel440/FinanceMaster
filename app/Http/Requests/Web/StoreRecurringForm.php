<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Recurring\StoreRecurringRuleRequest;

/** Düzenli işlem formu: API kuralları, yerel tutar yazımıyla. */
class StoreRecurringForm extends StoreRecurringRuleRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
