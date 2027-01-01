<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Models\TermDeposit;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

/** Vadeli hesabın kapanması: gün ve ele geçen toplam. Erken bozmada tutarı banka belirler (ADR 0095). */
class CloseTermDepositForm extends FormRequest
{
    use MoneyRules, NormalizesLocalAmounts;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function localAmountFields(): array
    {
        return ['received'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $opened = TermDeposit::where('user_id', $this->user()?->id)->find((int) $this->route('deposit'))?->opened_on->toDateString() ?? '2000-01-01';

        return [
            'closed_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$opened, 'before_or_equal:'.BusinessDate::todayString()],
            'received' => $this->positiveAmount(),
            'account_id' => ['nullable', 'integer'],
        ];
    }

    public function received(): int
    {
        return Money::parseMinor((string) $this->validated('received'));
    }

    /** Paranın girdiği hesap; boşsa yalnızca kayıt. */
    public function accountId(): ?int
    {
        return $this->filled('account_id') ? $this->integer('account_id') : null;
    }

    public function attributes(): array
    {
        return ['closed_on' => __('deposit.form.fields.closed_on'), 'received' => __('deposit.form.fields.received'), 'account_id' => __('deposit.form.fields.account_id')];
    }
}
