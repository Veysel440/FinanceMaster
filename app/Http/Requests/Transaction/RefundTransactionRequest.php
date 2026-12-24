<?php

namespace App\Http\Requests\Transaction;

use App\Http\Requests\Concerns\MoneyRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Harcamanın iadesi: ya yeni tutar ve tarih, ya da iadenin gelir olarak kayıtlı işlemi. */
class RefundTransactionRequest extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null; // Harcamanın sahipliğini denetleyici sınar.
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** İade gelir olarak kayıtlıysa o işlem; yeni kayıt yazılmaz, tutar ve tarih ondan alınır. */
            'income_transaction_id' => ['nullable', 'integer', Rule::exists('transactions', 'id')->where('user_id', $this->user()->id)->where('type', 'income')],
            'amount' => ['nullable', 'required_without:income_transaction_id', ...array_slice($this->positiveAmount(), 1)],
            'date' => ['nullable', 'required_without:income_transaction_id', 'date'],
        ];
    }
}
