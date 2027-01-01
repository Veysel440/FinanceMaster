<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Support\AmountInput;
use App\Models\TermDeposit;

/** Vadesi dolan hesabın yenilenmesi: eskisinden ele geçen tutar ve yeni hesap. Para birimi değişmez. */
class RenewTermDepositForm extends SaveTermDepositForm
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['received' => AmountInput::normalize($this->input('received')), 'currency' => $this->renewed()?->currency]);
    }

    public function rules(): array
    {
        $rules = parent::rules();
        if (($old = $this->renewed()) !== null) {
            $rules['opened_on'][] = 'after_or_equal:'.$old->matures_on->toDateString();
        }

        return [...$rules, 'received' => $this->positiveAmount()];
    }

    public function received(): int
    {
        return Money::parseMinor((string) $this->validated('received'));
    }

    protected function adds(): bool
    {
        return true;
    }

    /** Başkasınınki yok sayılır; denetleyici 404 döner. */
    private function renewed(): ?TermDeposit
    {
        return TermDeposit::where('user_id', $this->user()?->id)->find((int) $this->route('deposit'));
    }
}
