<?php

namespace App\Http\Requests\Debt;

use App\Models\Loan;

/** Gönderilmeyen alan değişmez. Hesap ve kategori sonraki taksitler için geçerlidir; tutar ve plan değişmez. */
class UpdateLoanRequest extends StoreLoanRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            /** Kredinin para biriminde bir hesap. */
            'account_id' => ['sometimes', 'required', 'integer', $this->payingAccount()],
            'category_id' => ['sometimes', 'required', 'integer', $this->usableCategory()],
        ];
    }

    public function after(): array
    {
        return [];
    }

    /** @return array{name: string, account_id: int, category_id: int} */
    public function details(Loan $loan): array
    {
        $data = $this->validated();

        return [
            'name' => (string) ($data['name'] ?? $loan->name),
            'account_id' => (int) ($data['account_id'] ?? $loan->account_id),
            'category_id' => (int) ($data['category_id'] ?? $loan->category_id),
        ];
    }
}
