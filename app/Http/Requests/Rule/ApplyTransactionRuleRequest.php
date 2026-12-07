<?php

namespace App\Http\Requests\Rule;

use Illuminate\Foundation\Http\FormRequest;

class ApplyTransactionRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** true: hiçbir şey yazılmaz, yalnızca kaç kaydın değişeceği döner. */
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
