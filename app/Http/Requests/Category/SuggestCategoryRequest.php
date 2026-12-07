<?php

namespace App\Http\Requests\Category;

use Illuminate\Foundation\Http\FormRequest;

class SuggestCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Yazılan açıklama. */
            'description' => ['required', 'string', 'max:255'],
            /** Verilirse aynı türdeki kayıtlar öne alınır. */
            'type' => ['sometimes', 'in:income,expense'],
            /** Verilirse hesaba bağlı kurallar da denenir. */
            'account_id' => ['sometimes', 'integer'],
            /** Verilirse tutar koşullu kurallar da denenir. */
            'amount' => ['sometimes', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99'],
        ];
    }
}
