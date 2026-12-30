<?php

namespace App\Http\Requests\Debt;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** "Fazladan ödersem?" denemesi (ADR 0043): en az bir tutar gerekir. */
class PayoffRequest extends FormRequest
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
            /** Yalnızca bu para birimindeki açık krediler hesaba girer. */
            'currency' => ['required', Rule::enum(Currency::class)],
            /** Taksitlere ek olarak her ay ayrılan tutar. */
            'monthly' => ['nullable', ...$this->nonNegativeAmount()],
            /** Bugün bir kez ödenen tutar. */
            'once' => ['nullable', ...$this->nonNegativeAmount()],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && $this->minor('monthly') + $this->minor('once') === 0) {
                $validator->errors()->add('monthly', __('debts.payoff.needAmount'));
            }
        }];
    }

    public function attributes(): array
    {
        return ['monthly' => __('debts.payoff.monthly'), 'once' => __('debts.payoff.once'), 'currency' => __('debts.person.currency')];
    }

    public function minor(string $field): int
    {
        return $this->filled($field) ? Money::parseMinor((string) $this->input($field)) : 0;
    }
}
