<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Vehicle\SaveVehicleRequest;

/** Araç formu: API kuralları, yerel tutar yazımıyla. */
class SaveVehicleForm extends SaveVehicleRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['mtv_amount'];
    }
}
