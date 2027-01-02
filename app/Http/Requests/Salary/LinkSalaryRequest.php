<?php

namespace App\Http\Requests\Salary;

use App\Models\SalaryLink;
use App\Services\Rents\Rents;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Maaşın bağlanacağı düzenli gelir ve ödemenin hangi ayın maaşı olduğu (ADR 0101). */
class LinkSalaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'recurring_rule_id' => ['bail', 'required', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                if (! Rents::eligible((int) $this->user()->id)->where('type', 'income')->whereKey($value)->exists()) {
                    $fail(__('salary.link.missing'));
                }
            }],
            /** Yatan para önceki ayın maaşıysa true. */
            'previous_month' => ['required', 'boolean'],
        ];
    }

    public function save(): void
    {
        SalaryLink::updateOrCreate(['user_id' => (int) $this->user()->id], ['recurring_rule_id' => (int) $this->validated('recurring_rule_id'), 'previous_month' => $this->boolean('previous_month')]);
    }

    public function attributes(): array
    {
        return ['recurring_rule_id' => __('salary.link.rule'), 'previous_month' => __('salary.link.month')];
    }
}
