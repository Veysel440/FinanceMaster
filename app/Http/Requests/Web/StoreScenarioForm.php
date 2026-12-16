<?php

namespace App\Http\Requests\Web;

use App\Models\Account;
use App\Services\Planning\Scenarios\Scenarios;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Yeni senaryo: ad boşsa şablonun adı kullanılır. Birim, açık hesaplardan birinin birimidir. */
class StoreScenarioForm extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:80'],
            'template' => ['required', Rule::in(Scenarios::TEMPLATES)],
            'currency' => ['required', 'string', Rule::exists(Account::class, 'currency')->where('user_id', $this->user()->id)->whereNull('archived_at')],
        ];
    }

    public function attributes(): array
    {
        return ['template' => __('scenarios.form.template')];
    }
}
