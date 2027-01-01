<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Circle\MarkCircleRoundRequest;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;

/** Dönem işaretleme formu: API kuralları, yerel tutar yazımıyla. */
class MarkCircleRoundForm extends MarkCircleRoundRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['paid'];
    }
}
