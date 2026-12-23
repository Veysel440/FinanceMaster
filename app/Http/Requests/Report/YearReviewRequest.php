<?php

namespace App\Http\Requests\Report;

use App\Domain\Money\Currency;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class YearReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Verilmezse bu yıl. */
            'year' => ['sometimes', 'integer', 'min:2000', 'max:'.BusinessDate::today()->year],
            /** Verilmezse kullanıcının ana para birimi. */
            'currency' => ['sometimes', Rule::in(Currency::codes())],
        ];
    }
}
