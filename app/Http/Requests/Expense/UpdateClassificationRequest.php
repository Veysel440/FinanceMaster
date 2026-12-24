<?php

namespace App\Http\Requests\Expense;

use App\Domain\Expense\ExpenseClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClassificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Kategorinin gider sınıfı; null seçimi siler (sınıflandırılmamış). */
            'expense_class' => ['present', 'nullable', 'string', Rule::in(ExpenseClass::values())],
        ];
    }
}
