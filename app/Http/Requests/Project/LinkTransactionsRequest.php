<?php

namespace App\Http\Requests\Project;

use App\Services\Projects\Projects;
use Illuminate\Foundation\Http\FormRequest;

/** Var olan işlemleri projeye bağlama (ADR 0067). */
class LinkTransactionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Bağlanacak işlemler. Başka projede olan, silinmiş ya da size ait olmayan kimlik atlanır. */
            'transaction_ids' => ['required', 'array', 'max:'.Projects::LINK_LIMIT],
            'transaction_ids.*' => ['integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['transaction_ids.required' => __('projects.link.nothing')];
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_values(array_unique(array_map(intval(...), $this->validated('transaction_ids'))));
    }
}
