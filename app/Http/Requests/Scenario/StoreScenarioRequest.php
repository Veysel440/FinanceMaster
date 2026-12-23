<?php

namespace App\Http\Requests\Scenario;

use App\Domain\Money\Currency;
use App\Models\Account;
use App\Services\Planning\Scenarios\Scenarios;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Yeni senaryo: ad boşsa şablonun adı kullanılır. Birim, açık hesaplardan birinin birimidir. */
class StoreScenarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Boşsa şablonun adı, kullanıcının dilinde. */
            'name' => ['nullable', 'string', 'max:80'],
            /** job_loss ve raise, en büyük düzenli geliri kullanan ilk değişikliği de ekler. */
            'template' => ['required', Rule::in(Scenarios::TEMPLATES)],
            /** Açık hesaplardan birinin para birimi. */
            'currency' => ['required', 'string', Rule::enum(Currency::class), Rule::exists(Account::class, 'currency')->where('user_id', $this->user()->id)->whereNull('archived_at')],
        ];
    }

    public function attributes(): array
    {
        return ['template' => __('scenarios.form.template')];
    }
}
