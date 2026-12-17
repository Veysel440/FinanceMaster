<?php

namespace App\Http\Requests\Concerns;

use App\Http\Support\AmountInput;

/** Bölme satırları: boş bırakılanlar düşer, tutarlar yerel yazımdan çevrilir. */
trait NormalizesSplits
{
    protected function normalizeSplits(): void
    {
        $rows = $this->input('splits');
        if (! is_array($rows)) {
            return;
        }
        $kept = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $category = $row['category_id'] ?? null;
            $amount = $row['amount'] ?? null;
            if (($category === null || $category === '') && ($amount === null || $amount === '')) {
                continue;
            }
            $kept[] = ['category_id' => $category, 'amount' => AmountInput::normalize($amount)];
        }
        $this->merge(['splits' => $kept]);
    }
}
