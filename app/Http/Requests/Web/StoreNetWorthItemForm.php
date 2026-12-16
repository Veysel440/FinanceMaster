<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Currency;
use App\Services\NetWorth\ItemKind;
use Illuminate\Validation\Rule;

/** Yeni varlık ya da borç: adı, türü, birimi ve ilk değeri. */
class StoreNetWorthItemForm extends SaveNetWorthValueForm
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::enum(ItemKind::class)],
            'currency' => ['required', Rule::enum(Currency::class)],
            ...parent::rules(),
        ];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'name' => __('networth.form.name'), 'kind' => __('networth.form.kind'), 'currency' => __('networth.form.currency')];
    }
}
