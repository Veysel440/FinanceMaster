<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Models\PersonalDebt;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

/** Kişiyle borcun geri ödemesi (ADR 0043). Kalandan fazlasını servis, kilit altında reddeder. */
class PayDebtForm extends FormRequest
{
    use MoneyRules;
    use NormalizesLocalAmounts;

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
        $opened = PersonalDebt::where('user_id', $this->user()->id)->whereKey((int) $this->route('debt'))->first()?->opened_on;

        return [
            'amount' => $this->positiveAmount(),
            'paid_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.($opened?->toDateString() ?? SaveDebtForm::EARLIEST), 'before_or_equal:'.BusinessDate::todayString()],
            'account_id' => ['nullable', 'integer', $this->ownActiveAccount()],
        ];
    }

    public function minor(): int
    {
        return Money::parseMinor((string) $this->validated('amount'));
    }

    public function accountId(): ?int
    {
        $id = $this->validated('account_id');

        return $id === null ? null : (int) $id;
    }

    public function attributes(): array
    {
        return ['amount' => __('debts.person.amount'), 'paid_on' => __('debts.person.date'), 'account_id' => __('debts.person.account')];
    }
}
