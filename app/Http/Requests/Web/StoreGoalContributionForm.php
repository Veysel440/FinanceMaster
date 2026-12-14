<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Goal\StoreGoalContributionRequest;

/**
 * Katkı formu. Kullanıcı tutarı hep artı yazar ve "Ayır / Geri al" seçer;
 * geri almada tutar API'nin beklediği eksi değere çevrilir. Eksi işaretli
 * yazılmış tutar seçimden bağımsız olarak olduğu gibi kalır.
 */
class StoreGoalContributionForm extends StoreGoalContributionRequest
{
    use NormalizesLocalAmounts {
        prepareForValidation as normalizeAmounts;
    }

    protected function localAmountFields(): array
    {
        return ['amount'];
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeAmounts();
        $amount = $this->input('amount');
        if ($this->input('kind') === 'withdraw' && is_string($amount) && $amount !== '' && ! str_starts_with($amount, '-')) {
            $this->merge(['amount' => '-'.$amount]);
        }
    }
}
