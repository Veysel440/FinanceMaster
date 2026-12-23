<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Scenario\SaveScenarioChangeRequest;

/** Senaryo değişikliği formu; tutar yerel yazımla ("1.234,56"). */
class SaveScenarioChangeForm extends SaveScenarioChangeRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
