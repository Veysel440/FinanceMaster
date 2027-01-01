<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Rent\SaveRentExpenseRequest;

/** Kira gideri formu: API kuralları, yerel tutar yazımıyla. */
class SaveRentExpenseForm extends SaveRentExpenseRequest
{
    use NormalizesLocalAmounts;

    /** Sayfada başka formlar da vardır; hata yalnızca burada görünür. */
    public const BAG = 'gider';

    protected $errorBag = self::BAG;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
