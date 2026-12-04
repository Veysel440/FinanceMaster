<?php

namespace App\Http\Requests\Planning;

use Illuminate\Foundation\Http\FormRequest;

class ForecastRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Kaç gün ileriye (7-90); verilmezse 30. */
            'days' => ['sometimes', 'integer', 'min:7', 'max:90'],
        ];
    }
}
