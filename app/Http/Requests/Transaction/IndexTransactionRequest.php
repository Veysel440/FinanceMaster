<?php

namespace App\Http\Requests\Transaction;

use Illuminate\Foundation\Http\FormRequest;

/** İşlem listesi filtreleri. Hepsi isteğe bağlıdır ve birlikte kullanılabilir. */
class IndexTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['nullable', 'in:income,expense'],
            'category_id' => ['nullable', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'project_id' => ['nullable', 'integer'],
            /** Açıklamada ya da kategori adında geçen metin. */
            'q' => ['nullable', 'string', 'max:100'],
            /** Bu tarihten itibaren (dahil), YYYY-MM-DD. */
            'from' => ['nullable', 'date_format:Y-m-d'],
            /** Bu tarihe kadar (dahil), YYYY-MM-DD. */
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
