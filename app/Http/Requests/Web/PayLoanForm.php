<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Services\Debts\Loans;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Taksit dışında yapılan kredi ödemesi: ara ödeme ya da erken kapama (ADR 0043). */
class PayLoanForm extends FormRequest
{
    use MoneyRules;
    use NormalizesLocalAmounts;

    public const CLOSE = 'close';

    public const EFFECTS = [Loans::SHORTER, Loans::LIGHTER, self::CLOSE];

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
            'effect' => ['required', Rule::in(self::EFFECTS)],
            'amount' => $this->positiveAmount(),
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::todayString()],
        ];
    }

    public function minor(): int
    {
        return Money::parseMinor((string) $this->validated('amount'));
    }

    public function attributes(): array
    {
        return ['amount' => __('debts.extra.amount'), 'paid_on' => __('debts.extra.date'), 'effect' => __('debts.extra.effect')];
    }
}
