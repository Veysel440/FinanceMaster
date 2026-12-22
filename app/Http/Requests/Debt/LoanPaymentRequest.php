<?php

namespace App\Http\Requests\Debt;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

/** Taksit dışında krediye ödenen tutar (ADR 0043). */
class LoanPaymentRequest extends FormRequest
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
            /** Bankaya ödenen tutar, kredinin para biriminde. */
            'amount' => $this->positiveAmount(),
            /** Gelecekte ve son yazılan ödemeden önce olamaz. */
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
