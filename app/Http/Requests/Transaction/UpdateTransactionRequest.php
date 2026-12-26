<?php

namespace App\Http\Requests\Transaction;

use App\Domain\Expense\ExpenseClass;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\SplitRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTransactionRequest extends FormRequest
{
    use MoneyRules, SplitRules;

    public function authorize()
    {
        return auth()->check();
    }

    public function rules()
    {
        return [
            'account_id' => ['sometimes', 'integer', $this->ownActiveAccount()],
            'category_id' => [
                'required', 'integer',
                Rule::exists('categories', 'id')->where(function ($query) {
                    $query->where('user_id', auth()->id())
                        ->orWhere('is_default', true);
                }),
            ],
            /** Yalnızca bu işlemin gider sınıfı; null siler, gönderilmezse korunur. */
            'expense_class' => ['sometimes', 'nullable', 'string', Rule::in(ExpenseClass::values())],
            /** İşlemin projesi; null bağı kaldırır, gönderilmezse korunur. */
            'project_id' => ['sometimes', 'nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', auth()->id())],
            'type' => 'required|in:income,expense',
            'amount' => $this->positiveAmount(),
            'date' => 'required|date',
            'description' => 'nullable|string|max:255',
            ...$this->splitRules(),
        ];
    }
}
