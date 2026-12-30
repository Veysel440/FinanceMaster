<?php

namespace App\Http\Requests\Budget;

use Illuminate\Foundation\Http\FormRequest;

class CopyBudgetsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Bütçelerin ekleneceği dönem ("2026-12"); kaynak ondan önceki dönemdir. */
            'month' => ['required', 'date_format:Y-m', 'regex:/^(20\d{2}|2100)-/'],
        ];
    }
}
