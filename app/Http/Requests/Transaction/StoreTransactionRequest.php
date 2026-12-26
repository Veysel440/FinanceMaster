<?php

namespace App\Http\Requests\Transaction;

use App\Domain\Expense\ExpenseClass;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\SplitRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransactionRequest extends FormRequest
{
    use MoneyRules, SplitRules;

    public function authorize()
    {
        return auth()->check();
    }

    public function rules()
    {
        return [
            'account_id' => ['nullable', 'integer', $this->ownActiveAccount()],
            'category_id' => [
                'required', 'integer',
                Rule::exists('categories', 'id')->where(function ($query) {
                    $query->where('user_id', auth()->id())
                        ->orWhere('is_default', true);
                }),
            ],
            /** Yalnızca bu işlemin gider sınıfı; boşsa kategorinin sınıfı geçerlidir. */
            'expense_class' => ['nullable', 'string', Rule::in(ExpenseClass::values())],
            /** İşlemin ait olduğu proje (ADR 0066). */
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', auth()->id())],
            'type' => 'required|in:income,expense',
            'amount' => $this->positiveAmount(),
            'date' => 'required|date',
            'description' => 'nullable|string|max:255',
            ...$this->splitRules(),
        ];
    }
}
