<?php

namespace App\Http\Requests\Import;

use App\Http\Requests\Concerns\MoneyRules;
use App\Services\Import\StatementParser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreImportRequest extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'account_id' => ['required', 'integer', $this->ownActiveAccount()],
            /** Önizlemede onaylanan satırlar; tamamı tek işlemde yazılır ya da hiçbiri yazılmaz. */
            'rows' => ['required', 'array', 'min:1', 'max:'.StatementParser::MAX_ROWS],
            'rows.*.date' => ['required', 'date_format:Y-m-d'],
            'rows.*.type' => ['required', 'in:income,expense'],
            'rows.*.amount' => $this->positiveAmount(),
            'rows.*.description' => ['nullable', 'string', 'max:255'],
            'rows.*.category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where(function ($query) {
                $query->where('user_id', $this->user()->id)->orWhere('is_default', true);
            })],
        ];
    }
}
