<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Circle\SaveSavingsCircleRequest;
use App\Http\Support\DecimalInput;
use Illuminate\Support\Arr;

/** Gün formu: API kuralları; miktar yerel yazımla gelir, sıralar "4" ya da "4, 9" yazılır. */
class SaveSavingsCircleForm extends SaveSavingsCircleRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['quantity' => DecimalInput::normalize($this->input('quantity'), app()->getLocale())]);
    }

    public function rules(): array
    {
        return [...Arr::except(parent::rules(), 'turns.*'), 'turns' => ['bail', 'nullable', 'string', 'max:60', 'regex:/^\s*\d{1,2}(\s*,\s*\d{1,2})*\s*$/D']];
    }

    public function turns(): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter(explode(',', (string) $this->input('turns')), fn (string $n) => trim($n) !== ''))));
    }

    public function messages(): array
    {
        return [...parent::messages(), 'turns.regex' => __('circle.error.turns')];
    }
}
