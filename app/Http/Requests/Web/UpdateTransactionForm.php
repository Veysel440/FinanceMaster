<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Concerns\NormalizesSplits;
use App\Http\Requests\Transaction\UpdateTransactionRequest;

/** İşlem düzeltme formu: API kuralları, yerel tutar yazımıyla. */
class UpdateTransactionForm extends UpdateTransactionRequest
{
    use NormalizesLocalAmounts, NormalizesSplits {
        NormalizesLocalAmounts::prepareForValidation as private normalizeAmounts;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeAmounts();
        $this->normalizeSplits();
        $this->normalizeFuel();
    }

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
