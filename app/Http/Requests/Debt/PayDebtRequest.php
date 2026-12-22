<?php

namespace App\Http\Requests\Debt;

use App\Domain\Money\Money;
use App\Support\BusinessDate;

/** Kişiyle borcun geri ödemesi (ADR 0043). Kalandan fazlasını servis, kilit altında reddeder. */
class PayDebtRequest extends StoreDebtRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Borcun para biriminde. */
            'amount' => $this->positiveAmount(),
            /** Borcun açıldığı günden önce ve gelecekte olamaz. */
            'paid_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->openedOn(), 'before_or_equal:'.BusinessDate::todayString()],
            /** Verilirse para bu hesaba girer (alacak) ya da bu hesaptan çıkar (borç). */
            'account_id' => ['nullable', 'integer', $this->ownActiveAccount()],
        ];
    }

    public function minor(): int
    {
        return Money::parseMinor((string) $this->validated('amount'));
    }

    public function attributes(): array
    {
        return ['amount' => __('debts.person.amount'), 'paid_on' => __('debts.person.date'), 'account_id' => __('debts.person.account')];
    }
}
