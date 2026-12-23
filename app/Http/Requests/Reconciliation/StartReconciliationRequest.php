<?php

namespace App\Http\Requests\Reconciliation;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Account;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

/** Bankada görünen bakiye ve günü. */
class StartReconciliationRequest extends FormRequest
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
            /** Hesap bakiyesiyle aynı işarette, hesabın biriminde: kart borcu ve eksi bakiye negatiftir. */
            'bank_balance' => ['required', ...$this->signedAmount()],
            /** Bakiyenin ait olduğu günün sonu (Y-m-d); en geç bugün, en erken son mutabakatın günü. */
            'statement_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['bank_balance' => __('reconcile.form.amount'), 'statement_on' => __('reconcile.form.date')];
    }

    /** Uygulamadaki işaretle: kart borcu ve eksi bakiye negatiftir. */
    public function signedMinor(Account $account): int
    {
        return Money::parseMinor((string) $this->validated('bank_balance'));
    }
}
