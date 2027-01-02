<?php

namespace App\Http\Requests\Salary;

use App\Domain\Money\Money;
use App\Domain\Salary\Payroll;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\SalaryEntry;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Brüt maaş ya da o aya özel ödeme (ADR 0100). Ay "2027-06" biçimindedir ve bu yıldandır. */
class SaveSalaryEntryRequest extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $year = BusinessDate::today()->year;

        return [
            'kind' => ['required', 'string', Rule::in(SalaryEntry::KINDS)],
            /** Bu yılın bir ayı: "2027-06". */
            'month' => ['bail', 'required', 'string', 'regex:/^'.$year.'-(0[1-9]|1[0-2])$/D', function (string $attribute, mixed $value, Closure $fail) use ($year) {
                if (Payroll::rules($year) === null) {
                    $fail(__('salary.unknownYear', ['year' => $year]));
                }
            }],
            // Maaşta 0: o aydan sonra maaş yok.
            'gross' => $this->input('kind') === SalaryEntry::SALARY ? ['required', ...$this->nonNegativeAmount()] : $this->positiveAmount(),
            /** Yalnızca `salary` türünde: yeni işveren vergiyi sıfırdan hesaplar. */
            'new_job' => ['sometimes', 'boolean'],
        ];
    }

    public function save(): SalaryEntry
    {
        $kind = (string) $this->validated('kind');

        return SalaryEntry::updateOrCreate([
            'user_id' => (int) $this->user()->id,
            'month' => $this->validated('month').'-01',
            'kind' => $kind,
        ], [
            'gross_minor' => Money::parseMinor((string) $this->validated('gross')),
            'new_job' => $kind === SalaryEntry::SALARY && $this->boolean('new_job'),
        ]);
    }

    public function attributes(): array
    {
        return ['kind' => __('salary.form.kind'), 'month' => __('salary.form.month'), 'gross' => __('salary.form.gross')];
    }
}
