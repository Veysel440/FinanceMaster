<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Domain\Salary\Payroll;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Support\AmountInput;
use App\Models\SalaryEntry;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Brüt maaş ya da o aya özel ödeme (ADR 0100). Ay "2027-06" biçimindedir ve bu yıldandır. */
class SaveSalaryEntryForm extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['gross' => AmountInput::normalize($this->input('gross'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $year = BusinessDate::today()->year;

        return [
            'kind' => ['required', 'string', Rule::in(SalaryEntry::KINDS)],
            'month' => ['bail', 'required', 'string', 'regex:/^'.$year.'-(0[1-9]|1[0-2])$/D', function (string $attribute, mixed $value, Closure $fail) use ($year) {
                if (Payroll::rules($year) === null) {
                    $fail(__('salary.unknownYear', ['year' => $year]));
                }
            }],
            // Maaşta 0: o aydan sonra maaş yok.
            'gross' => $this->input('kind') === SalaryEntry::SALARY ? ['required', ...$this->nonNegativeAmount()] : $this->positiveAmount(),
            'new_job' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array{month: string, kind: string, gross_minor: int, new_job: bool} */
    public function entry(): array
    {
        $kind = (string) $this->validated('kind');

        return [
            'month' => $this->validated('month').'-01',
            'kind' => $kind,
            'gross_minor' => Money::parseMinor((string) $this->validated('gross')),
            'new_job' => $kind === SalaryEntry::SALARY && $this->boolean('new_job'),
        ];
    }

    public function attributes(): array
    {
        return ['kind' => __('salary.form.kind'), 'month' => __('salary.form.month'), 'gross' => __('salary.form.gross')];
    }
}
