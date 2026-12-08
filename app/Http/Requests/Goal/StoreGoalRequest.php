<?php

namespace App\Http\Requests\Goal;

use App\Http\Requests\Concerns\MoneyRules;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

class StoreGoalRequest extends FormRequest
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
            /** Varsa şimdiye kadar biriken tutar; hedefin açılış katkısı olarak yazılır. */
            'current_amount' => ['nullable', ...$this->nonNegativeAmount()],
            'end_date' => 'required|date|after:'.BusinessDate::todayString(),
        ];
    }
}
