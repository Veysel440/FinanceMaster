<?php

namespace App\Http\Requests\Concerns;

use App\Actions\Transactions\SyncTransactionSplits;

/**
 * İşlem bölme alanlarının biçimi. Toplam, sahiplik ve tekrar denetimi işlemin
 * kilitli hâline bakar; SyncTransactionSplits içindedir. MoneyRules ile kullanılır.
 */
trait SplitRules
{
    /** @return array<string, string> Hata metninde "splits.0.amount" yerine okunur ad. */
    public function attributes(): array
    {
        return [
            'splits.*.category_id' => __('transactions.split.field.category'),
            'splits.*.amount' => __('transactions.split.field.amount'),
        ];
    }

    /** @return array<string, list<string>> */
    protected function splitRules(): array
    {
        return [
            'splits' => ['sometimes', 'nullable', 'array', 'list', 'max:'.SyncTransactionSplits::MAX],
            'splits.*' => ['array:category_id,amount'],
            'splits.*.category_id' => ['required', 'integer', 'min:1'],
            'splits.*.amount' => $this->positiveAmount(),
        ];
    }
}
