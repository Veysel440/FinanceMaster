<?php

namespace App\Http\Requests\Web;

use App\Services\Reconciliation\Reconciliations;
use Illuminate\Foundation\Http\FormRequest;

/** Mutabakatı tamamlama: bankada görünmeyen hareketler ve kalan farkın çaresi. */
class CompleteReconciliationForm extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pending' => ['nullable', 'array', 'max:'.Reconciliations::MAX_PENDING],
            'pending.*' => ['required', 'string', 'regex:/^[tr][1-9]\d{0,17}$/D'],
            'action' => ['required', 'in:match,record,opening'],
            // Sayfada görünen fark (kuruş): düzeltme yalnızca hâlâ aynıysa yazılır.
            'gap' => ['required_unless:action,match', 'integer'],
        ];
    }

    /** @return list<string> */
    public function pending(): array
    {
        return array_values(array_unique($this->validated('pending') ?? []));
    }

    public function fix(): ?string
    {
        $action = (string) $this->validated('action');

        return $action === 'match' ? null : $action;
    }
}
