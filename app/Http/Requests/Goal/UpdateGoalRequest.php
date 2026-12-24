<?php

namespace App\Http\Requests\Goal;

use App\Http\Requests\Concerns\MoneyRules;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGoalRequest extends FormRequest
{
    use MoneyRules;

    public function authorize()
    {
        return auth()->check();
    }

    public function rules()
    {
        return [
            'title' => 'sometimes|required|string|max:255',
            'target_amount' => ['sometimes', ...$this->positiveAmount()],
            /** Biriken tutar burada değişmez; `POST /goals/{id}/contributions` ile katkı eklenir. */
            'current_amount' => ['prohibited'],
            'end_date' => 'sometimes|required|date|after:'.BusinessDate::todayString(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['current_amount.prohibited' => __('Biriken tutar doğrudan değiştirilemez; hedefe katkı ekleyin.')];
    }
}
