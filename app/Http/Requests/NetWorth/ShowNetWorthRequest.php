<?php

namespace App\Http\Requests\NetWorth;

use Illuminate\Foundation\Http\FormRequest;

class ShowNetWorthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Kaç ay geriye (1-24); verilmezse 12. */
            'months' => ['sometimes', 'integer', 'min:1', 'max:'.(int) config('market.history_months')],
        ];
    }
}
