<?php

namespace App\Http\Requests\Debt;

use App\Services\Debts\Loans;
use Illuminate\Validation\Rule;

/** Ara ödeme: kalan borç aynı oranla yeniden planlanır. */
class ExtraLoanPaymentRequest extends LoanPaymentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            /** shorter: taksit aynı kalır, süre kısalır; lighter: süre aynı kalır, taksit düşer. */
            'effect' => ['required', Rule::in([Loans::SHORTER, Loans::LIGHTER])],
        ];
    }

    /** @return 'shorter'|'lighter' */
    public function effect(): string
    {
        return $this->validated('effect') === Loans::LIGHTER ? Loans::LIGHTER : Loans::SHORTER;
    }
}
