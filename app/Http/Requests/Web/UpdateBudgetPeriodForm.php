<?php

namespace App\Http\Requests\Web;

use App\Domain\Budget\BudgetPeriods;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBudgetPeriodForm extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'budget_start_day' => ['required', 'integer', 'between:1,31'],
            'budget_start_shift' => ['required', 'string', Rule::in(BudgetPeriods::SHIFTS)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'budget_start_day' => __('budgets.period.day'),
            'budget_start_shift' => __('budgets.period.shift'),
        ];
    }
}
