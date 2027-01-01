<?php

namespace App\Http\Requests\Deposit;

use App\Domain\Money\Money;
use App\Models\TermDeposit;
use Illuminate\Support\Arr;

/** Vadesi dolan hesabın yenilenmesi: eskisinden ele geçen tutar ve yeni hesap. Para birimi değişmez. */
class RenewTermDepositRequest extends SaveTermDepositRequest
{
    public function rules(): array
    {
        $rules = Arr::except(parent::rules(), 'currency');
        if (($old = $this->renewed()) !== null) {
            $rules['opened_on'][] = 'after_or_equal:'.$old->matures_on->toDateString();
        }

        return [
            ...$rules,
            /** Eskisinden ele geçen toplam, anapara dâhil. */
            'received' => $this->positiveAmount(),
        ];
    }

    public function received(): int
    {
        return Money::parseMinor((string) $this->validated('received'));
    }

    protected function adds(): bool
    {
        return true;
    }

    /** Başkasınınki de yoktur: 404. */
    protected function currency(): string
    {
        return $this->renewed()->currency ?? abort(404);
    }

    private function renewed(): ?TermDeposit
    {
        return TermDeposit::where('user_id', $this->user()?->id)->find((int) $this->route('deposit'));
    }
}
