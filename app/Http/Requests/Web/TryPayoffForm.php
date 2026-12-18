<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Fazladan ödersem?" denemesi (ADR 0043). Veritabanına yazılmaz; tutarlar
 * adreste görünmesin diye son deneme oturumda durur (ADR 0042 ile aynı yol).
 *
 * @phpstan-type Stored array{currency: string, monthly: int, once: int}
 */
class TryPayoffForm extends FormRequest
{
    use MoneyRules;
    use NormalizesLocalAmounts;

    private const SESSION_KEY = 'payoff_trial';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function localAmountFields(): array
    {
        return ['monthly', 'once'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'currency' => ['required', Rule::enum(Currency::class)],
            'monthly' => ['nullable', ...$this->nonNegativeAmount()],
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

    public function remember(): void
    {
        $this->session()->put(self::SESSION_KEY, [
            'currency' => (string) $this->validated('currency'), 'monthly' => $this->minor('monthly'), 'once' => $this->minor('once'),
        ]);
    }

    /** @return Stored|null */
    public static function stored(Request $request): ?array
    {
        return $request->session()->get(self::SESSION_KEY);
    }

    private function minor(string $field): int
    {
        return $this->filled($field) ? Money::parseMinor((string) $this->input($field)) : 0;
    }
}
