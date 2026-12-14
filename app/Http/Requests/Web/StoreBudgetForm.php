<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Budget\StoreBudgetRequest;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;

/** Bütçe formu: API kuralları (ay başına tek bütçe dahil), yerel tutar yazımıyla. */
class StoreBudgetForm extends StoreBudgetRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
