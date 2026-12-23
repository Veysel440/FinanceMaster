<?php

namespace App\Http\Requests\NetWorth;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

/** Bir günün değeri. Sıfır yazılabilir (biten borç); ileri tarih yazılamaz. */
class SaveNetWorthValueRequest extends FormRequest
{
    use MoneyRules;

    public const EARLIEST = '2000-01-01';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Kalemin biriminde, ondalık metin. Borç da artı yazılır; yönünü kalemin türü belirler. */
            'amount' => ['required', ...$this->nonNegativeAmount()],
            /** Değerin günü (Y-m-d), en geç bugün. */
            'valued_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['amount' => __('networth.form.amount'), 'valued_on' => __('networth.form.valuedOn')];
    }

    public function minor(): int
    {
        return Money::parseMinor((string) $this->validated('amount'));
    }
}
