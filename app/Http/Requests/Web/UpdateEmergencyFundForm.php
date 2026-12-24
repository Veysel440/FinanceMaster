<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Planning\UpdateEmergencyFundRequest;

/** Acil durum fonu formu: API kuralları, yerel tutar yazımıyla. */
class UpdateEmergencyFundForm extends UpdateEmergencyFundRequest
{
    use NormalizesLocalAmounts {
        prepareForValidation as private normalizeAmounts;
    }

    /** İşaretsiz kutular gönderilmez. */
    protected function prepareForValidation(): void
    {
        $this->normalizeAmounts();
        $this->merge(['account_ids' => $this->input('account_ids', []), 'assets' => $this->input('assets', [])]);
    }

    protected function localAmountFields(): array
    {
        return ['monthly_expense', 'monthly_contribution', 'other_savings'];
    }
}
