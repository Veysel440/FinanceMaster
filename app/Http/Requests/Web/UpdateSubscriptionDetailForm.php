<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Recurring\UpdateSubscriptionDetailRequest;

/** Abonelik işaretleri formu; tutar yerel yazımla. */
class UpdateSubscriptionDetailForm extends UpdateSubscriptionDetailRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['alternative_amount'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Sayfada her aboneliğin ayrı formu var: hata yalnızca gönderilende görünür.
        $this->errorBag = 'abonelik-'.(int) $this->route('recurring_rule');

        return parent::rules();
    }
}
