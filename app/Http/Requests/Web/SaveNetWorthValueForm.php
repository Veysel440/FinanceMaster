<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\NetWorth\SaveNetWorthValueRequest;

/** Değer formu; tutar yerel yazımla ("1.234,56"). */
class SaveNetWorthValueForm extends SaveNetWorthValueRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
