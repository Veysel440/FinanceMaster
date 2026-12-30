<?php

namespace App\Http\Requests\Expense;

use App\Domain\Expense\ExpenseClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveClassificationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'classes' => ['required', 'list', 'max:500'],
            'classes.*.category_id' => ['required', 'integer', 'distinct'],
            /** null seçimi siler (sınıflandırılmamış). */
            'classes.*.expense_class' => ['present', 'nullable', 'string', Rule::in(ExpenseClass::values())],
        ];
    }
}
