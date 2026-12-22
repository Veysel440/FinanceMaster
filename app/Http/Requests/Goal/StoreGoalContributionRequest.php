<?php

namespace App\Http\Requests\Goal;

use App\Http\Requests\Concerns\MoneyRules;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

class StoreGoalContributionRequest extends FormRequest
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
            /** Artı: hedefe ayrılan; eksi: hedeften geri alınan. Sıfır olamaz. */
            'amount' => ['required', ...$this->signedAmount(), function (string $attribute, mixed $value, \Closure $fail) {
                if (is_numeric($value) && (float) $value == 0.0) {
                    $fail(__('errors.goal.contributionZero'));
                }
            }],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::todayString()],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
