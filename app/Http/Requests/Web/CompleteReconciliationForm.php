<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Reconciliation\CompleteReconciliationRequest;

/** Tamamlama formu; sayfada görünen fark kuruş olarak gelir. */
class CompleteReconciliationForm extends CompleteReconciliationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['difference']);

        return [...$rules, 'gap' => ['required_unless:action,match', 'integer']];
    }

    public function seenGap(): ?int
    {
        return $this->integer('gap');
    }
}
