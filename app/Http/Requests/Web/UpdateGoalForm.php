<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Goal\UpdateGoalRequest;

/** Hedef düzeltme formu: biriken tutar burada değişmez (katkıyla değişir). */
class UpdateGoalForm extends UpdateGoalRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['target_amount'];
    }
}
