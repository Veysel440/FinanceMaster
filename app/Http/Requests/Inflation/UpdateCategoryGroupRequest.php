<?php

namespace App\Http\Requests\Inflation;

use App\Domain\Inflation\CpiGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Kategorinin bağlanacağı TÜFE grubu; null verilirse seçim silinir ve addan tahmin edilir. */
            'cpi_group' => ['present', 'nullable', 'string', Rule::in(CpiGroup::values())],
        ];
    }
}
