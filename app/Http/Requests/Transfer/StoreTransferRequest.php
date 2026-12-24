<?php

namespace App\Http\Requests\Transfer;

use App\Http\Requests\Concerns\MoneyRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreTransferRequest extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from_account_id' => ['required', 'integer', $this->ownActiveAccount()],
            'to_account_id' => ['required', 'integer', 'different:from_account_id', $this->ownActiveAccount()],
            /** Gönderen hesabın para biriminde. */
            'amount' => $this->positiveAmount(),
            /** Alan hesabın para biriminde, hesaba giren tutar. Para birimleri farklıysa zorunludur (ADR 0076). */
            'to_amount' => ['nullable', ...array_slice($this->positiveAmount(), 1)],
            'date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
