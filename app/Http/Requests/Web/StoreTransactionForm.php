<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Concerns\NormalizesSplits;
use App\Http\Requests\Transaction\StoreTransactionRequest;

/** İşlem formu: API kuralları, yerel tutar yazımıyla ("1.234,56"). */
class StoreTransactionForm extends StoreTransactionRequest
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
