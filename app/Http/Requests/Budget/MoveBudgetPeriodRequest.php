<?php

namespace App\Http\Requests\Budget;

use Illuminate\Foundation\Http\FormRequest;

class MoveBudgetPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Dönemin ilk günü (Y-m-d), kuralın gününden en çok 10 gün uzakta; null dönemi kurala döndürür. */
            'starts_on' => ['present', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['starts_on' => __('budgets.period.startsOn')];
    }
}
