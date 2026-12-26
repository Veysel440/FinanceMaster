<?php

namespace App\Http\Requests\Budget;

use App\Http\Requests\Budget\Concerns\ChecksUniqueBudgetMonth;
use App\Http\Requests\Concerns\MoneyRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBudgetRequest extends FormRequest
{
    use ChecksUniqueBudgetMonth;
    use MoneyRules;

    public function authorize()
    {
        return auth()->check();
    }

    public function rules()
    {
        return [
            'category_id' => [
                'required', 'integer',
                Rule::exists('categories', 'id')->where(function ($query) {
                    $query->where('user_id', auth()->id())
                        ->orWhere('is_default', true);
                }),
            ],
            'amount' => $this->positiveAmount(),
            'month' => 'required|date_format:Y-m',
        ];
    }

    public function validatedWithMonth()
    {
        $validated = $this->validated();
        $validated['month'] = $validated['month'].'-01';

        return $validated;
    }

    protected function ignoredBudgetId(): ?int
    {
        return (int) $this->route('budget');
    }
}
