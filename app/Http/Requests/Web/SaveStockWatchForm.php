<?php

namespace App\Http\Requests\Web;

/** Takip listesine ekleme ve not (ADR 0097). Hisse koduyla gelir; kod kuralları ortaktır. */
class SaveStockWatchForm extends StoreStockForm
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'note' => ['nullable', 'string', 'max:200']];
    }

    public function attributes(): array
    {
        return ['note' => __('stocks.watch.note')];
    }
}
