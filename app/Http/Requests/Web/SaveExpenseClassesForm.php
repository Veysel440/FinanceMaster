<?php

namespace App\Http\Requests\Web;

use App\Domain\Expense\ExpenseClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Bütün kategorilerin gider sınıfı tek formda. */
class SaveExpenseClassesForm extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'classes' => ['required', 'array', 'max:500'],
            'classes.*' => ['nullable', 'string', Rule::in(ExpenseClass::values())],
        ];
    }

    /** @return array<int, string|null> */
    public function classes(): array
    {
        $classes = [];
        foreach ((array) $this->validated('classes') as $id => $class) {
            $classes[(int) $id] = $class;
        }

        return $classes;
    }
}
