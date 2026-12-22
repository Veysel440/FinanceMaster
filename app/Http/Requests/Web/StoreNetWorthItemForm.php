<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\NetWorth\StoreNetWorthItemRequest;

/** Yeni kalem formu; tutar yerel yazımla ("1.234,56"). */
class StoreNetWorthItemForm extends StoreNetWorthItemRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
