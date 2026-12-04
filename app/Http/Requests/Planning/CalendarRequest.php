<?php

namespace App\Http\Requests\Planning;

use Illuminate\Foundation\Http\FormRequest;

class CalendarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Ay (YYYY-AA); verilmezse bu ay. */
            'month' => ['sometimes', 'date_format:Y-m'],
        ];
    }
}
