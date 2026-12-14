<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Rule\UpdateTransactionRuleRequest;

/**
 * Kategori kuralı formu: API kuralları, yerel tutar yazımıyla. Formda "Açık"
 * kutusu işaretsizken gizli alan 0 gönderir; tutar sınırı boşsa kaldırılır.
 */
class UpdateRuleForm extends UpdateTransactionRuleRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount_min', 'amount_max'];
    }
}
