<?php

namespace App\Http\Requests\Goal;

use App\Http\Requests\Concerns\MoneyRules;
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
            'title' => 'required|string|max:255',
            'target_amount' => $this->positiveAmount(),
            'current_amount' => ['nullable', ...$this->nonNegativeAmount()],
            'end_date' => 'required|date|after:today',
        ];
    }
}
