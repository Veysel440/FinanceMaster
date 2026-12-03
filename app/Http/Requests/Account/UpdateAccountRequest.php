<?php

namespace App\Http\Requests\Account;

use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Para birimi değiştirilemez: geçmiş hareketler o birimde kayıtlı. */
class UpdateAccountRequest extends FormRequest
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
            'name' => [
                'sometimes', 'required', 'string', 'max:60',
                Rule::unique('accounts')->where('user_id', $this->user()->id)->ignore((int) $this->route('account')),
            ],
            'type' => ['sometimes', 'required', Rule::in(Account::TYPES)],
            'opening_balance' => ['sometimes', 'required', ...$this->signedAmount()],
            'currency' => ['prohibited'],
        ];
    }
}
