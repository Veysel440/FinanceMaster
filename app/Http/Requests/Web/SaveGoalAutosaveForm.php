<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Goal\SaveGoalAutosaveRequest;

/** Otomatik birikim formu; tutar ve yüzde yerel yazımla ("12,5"). */
class SaveGoalAutosaveForm extends SaveGoalAutosaveRequest
{
    use NormalizesLocalAmounts;

    /** Aynı sayfadaki katkı formuyla hata çakışmasın. */
    protected $errorBag = 'autosave';

    protected function localAmountFields(): array
    {
        return ['amount', 'percent'];
    }
}
