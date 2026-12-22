<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Debt\ExtraLoanPaymentRequest;
use App\Services\Debts\Loans;
use Illuminate\Validation\Rule;

/** Kredi ödeme formu: ara ödeme ile erken kapama aynı formda seçilir. */
class PayLoanForm extends ExtraLoanPaymentRequest
{
    use NormalizesLocalAmounts;

    public const CLOSE = 'close';

    public const EFFECTS = [Loans::SHORTER, Loans::LIGHTER, self::CLOSE];

    protected function localAmountFields(): array
    {
        return ['amount'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'effect' => ['required', Rule::in(self::EFFECTS)]];
    }

    public function closes(): bool
    {
        return $this->validated('effect') === self::CLOSE;
    }
}
