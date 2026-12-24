<?php

namespace App\Http\Requests\Budget\Concerns;

use App\Interface\BudgetRepositoryInterface;
use Illuminate\Validation\Validator;

/**
 * Aynı kategori ve ay için ikinci bir bütçe açılmasını engeller.
 * Veritabanındaki benzersiz anahtar son güvencedir; bu kural kullanıcıya
 * 500 yerine anlaşılır bir 422 mesajı verir.
 */
trait ChecksUniqueBudgetMonth
{
    abstract protected function ignoredBudgetId(): ?int;

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $exists = app(BudgetRepositoryInterface::class)->existsForMonth(
                    (int) auth()->id(),
                    (int) $this->input('category_id'),
                    $this->input('month').'-01',
                    $this->ignoredBudgetId(),
                );

                if ($exists) {
                    $validator->errors()->add('month', __('Bu kategori için bu ayda zaten bir bütçe var.'));
                }
            },
        ];
    }
}
