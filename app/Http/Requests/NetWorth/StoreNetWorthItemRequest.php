<?php

namespace App\Http\Requests\NetWorth;

use App\Domain\Money\Currency;
use App\Services\NetWorth\ItemKind;
use Illuminate\Validation\Rule;

/** Yeni varlık ya da borç: adı, türü, birimi ve ilk değeri. */
class StoreNetWorthItemRequest extends SaveNetWorthValueRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            /** Son ikisi borçtur. */
            'kind' => ['required', Rule::enum(ItemKind::class)],
            /** Sonradan değiştirilemez. */
            'currency' => ['required', Rule::enum(Currency::class)],
            ...parent::rules(),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...parent::attributes(), 'name' => __('networth.form.name'), 'kind' => __('networth.form.kind'), 'currency' => __('networth.form.currency')];
    }
}
