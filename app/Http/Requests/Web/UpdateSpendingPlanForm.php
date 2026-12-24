<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Planning\UpdateSpendingPlanRequest;

/** Harcama planı formu: API kuralları, yerel tutar yazımıyla. */
class UpdateSpendingPlanForm extends UpdateSpendingPlanRequest
{
    use NormalizesLocalAmounts {
        prepareForValidation as private normalizeAmounts;
    }

    /** İşaretsiz kutular gönderilmez: hiçbiri seçili değilse varsayılan hesaplara dönülür. */
    protected function prepareForValidation(): void
    {
        $this->normalizeAmounts();
        $this->merge(['account_ids' => $this->input('account_ids', [])]);
    }

    protected function localAmountFields(): array
    {
        return ['reserve', 'savings'];
    }
}
