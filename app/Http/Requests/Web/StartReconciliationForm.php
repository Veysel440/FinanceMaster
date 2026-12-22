<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Reconciliation\StartReconciliationRequest;
use App\Models\Account;

/**
 * Bankada görünen bakiye. İşaret ayrı kutudan gelir: telefonun sayı
 * klavyesinde eksi yoktur ve kartta bankanın "borç" dediği tutar artı yazılır.
 */
class StartReconciliationForm extends StartReconciliationRequest
{
    use NormalizesLocalAmounts;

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
            'statement_on' => parent::rules()['statement_on'],
        ];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'amount' => __('reconcile.form.amount')];
    }

    public function signedMinor(Account $account): int
    {
        $minor = Money::parseMinor((string) $this->validated('amount'));

        return $account->isCreditCard() !== $this->boolean('opposite') ? -$minor : $minor;
    }
}
