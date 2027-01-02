<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Support\AmountInput;
use App\Models\PensionContract;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Bireysel emeklilik sözleşmesi: ekleme ve düzeltme (ADR 0102). */
class SavePensionContractForm extends FormRequest
{
    use MoneyRules;

    private const AMOUNTS = ['monthly', 'paid', 'savings', 'state_paid', 'state_value'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(collect(self::AMOUNTS)->mapWithKeys(fn (string $field) => [$field => AmountInput::normalize($this->input($field))])->all());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $today = BusinessDate::todayString();

        return [
            'company' => ['bail', 'required', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail) {
                if ($this->route('contract') === null && PensionContract::where('user_id', $this->user()->id)->count() >= PensionContract::MAX_PER_USER) {
                    $fail(__('pension.error.limit', ['max' => PensionContract::MAX_PER_USER]));
                }
            }],
            // Sistem 2003'te başladı.
            'started_on' => ['required', 'date_format:Y-m-d', 'after:2002-12-31', 'before_or_equal:'.$today],
            'retires_on' => ['nullable', 'date_format:Y-m-d', 'after:2002-12-31', 'before:2100-01-01'],
            'monthly' => ['nullable', ...$this->nonNegativeAmount()],
            'paid' => ['required', ...$this->nonNegativeAmount()],
            'savings' => ['required', ...$this->nonNegativeAmount()],
            'state_paid' => ['required', ...$this->nonNegativeAmount()],
            'state_value' => ['required', ...$this->nonNegativeAmount()],
            'valued_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:started_on', 'before_or_equal:'.$today],
        ];
    }

    /** @return array<string, string|int|null> */
    public function contract(): array
    {
        $data = $this->validated();
        $row = ['company' => (string) $data['company'], 'started_on' => (string) $data['started_on'], 'retires_on' => $data['retires_on'] ?? null, 'valued_on' => (string) $data['valued_on']];
        foreach (self::AMOUNTS as $field) {
            $row[$field.'_minor'] = ($data[$field] ?? null) === null ? null : Money::parseMinor((string) $data[$field]);
        }

        return $row;
    }

    public function attributes(): array
    {
        return (array) __('pension.form.fields');
    }
}
