<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

/** Bir günün değeri. Sıfır yazılabilir (biten borç); ileri tarih yazılamaz. */
class SaveNetWorthValueForm extends FormRequest
{
    use MoneyRules;
    use NormalizesLocalAmounts;

    public const EARLIEST = '2000-01-01';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function localAmountFields(): array
    {
        return ['amount'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', ...$this->nonNegativeAmount()],
            'valued_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
        ];
    }

    public function attributes(): array
    {
        return ['amount' => __('networth.form.amount'), 'valued_on' => __('networth.form.valuedOn')];
    }

    public function minor(): int
    {
        return Money::parseMinor((string) $this->validated('amount'));
    }
}
