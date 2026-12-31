<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\FuelFields;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Concerns\NormalizesSplits;
use App\Http\Requests\Transaction\StoreTransactionRequest;

/** İşlem formu: API kuralları, yerel tutar yazımıyla ("1.234,56"). */
class StoreTransactionForm extends StoreTransactionRequest
{
    use FuelFields, NormalizesLocalAmounts, NormalizesSplits {
        NormalizesLocalAmounts::prepareForValidation as private normalizeAmounts;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeAmounts();
        $this->normalizeSplits();
        $this->normalizeFuel();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->fuelRules()];
    }

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
