<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Scenario\StoreScenarioRequest;

/** Yeni senaryo formu; tutar yerel yazımla ("1.234,56"). */
class StoreScenarioForm extends StoreScenarioRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
