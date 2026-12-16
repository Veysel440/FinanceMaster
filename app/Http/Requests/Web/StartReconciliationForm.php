<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Models\Account;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Bankada görünen bakiye. İşaret ayrı kutudan gelir: telefonun sayı
 * klavyesinde eksi yoktur ve kartta bankanın "borç" dediği tutar artı yazılır.
 */
class StartReconciliationForm extends FormRequest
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
            'opposite' => ['nullable', 'boolean'],
            'statement_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
        ];
    }

    public function attributes(): array
    {
        return ['amount' => __('reconcile.form.amount'), 'statement_on' => __('reconcile.form.date')];
    }

    /** Uygulamadaki işaretle: kart borcu ve eksi bakiye negatiftir. */
    public function signedMinor(Account $account): int
    {
        $minor = Money::parseMinor((string) $this->validated('amount'));

        return $account->isCreditCard() !== $this->boolean('opposite') ? -$minor : $minor;
    }
}
