<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Debt\StoreLoanRequest;
use Illuminate\Support\Arr;

/** Kredi formu (ADR 0043): API kuralları, yerel tutar yazımıyla. Düzenlemede yalnızca ad, hesap ve kategori değişir. */
class SaveLoanForm extends StoreLoanRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount', 'installment'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->route('loan') === null ? parent::rules() : Arr::only(parent::rules(), ['name', 'account_id', 'category_id']);
    }

    public function after(): array
    {
        return $this->route('loan') === null ? parent::after() : [];
    }

    /** @return array{name: string, account_id: int, category_id: int} */
    public function details(int $categoryId): array
    {
        return ['name' => (string) $this->validated('name'), 'account_id' => (int) $this->validated('account_id'), 'category_id' => $categoryId];
    }
}
