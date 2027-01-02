<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Support\AmountInput;
use App\Models\ZakatPayment;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Verilen zekât, fitre ya da sadaka (ADR 0102). */
class StoreZakatPaymentForm extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['amount' => AmountInput::normalize($this->input('amount'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['bail', 'required', Rule::in(ZakatPayment::KINDS), function (string $attribute, mixed $value, Closure $fail) {
                if (ZakatPayment::where('user_id', $this->user()->id)->count() >= ZakatPayment::MAX_PER_USER) {
                    $fail(__('zakat.error.limit', ['max' => ZakatPayment::MAX_PER_USER]));
                }
            }],
            'amount' => ['required', ...$this->positiveAmount()],
            'paid_on' => ['required', 'date_format:Y-m-d', 'after:1999-12-31', 'before_or_equal:'.BusinessDate::todayString()],
            'account_id' => ['nullable', 'integer', $this->ownActiveAccount()->where('currency', 'TRY')],
            'note' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('zakat.pay.fields');
    }
}
