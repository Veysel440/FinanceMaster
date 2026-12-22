<?php

namespace App\Http\Requests\Recurring;

use App\Models\RecurringRule;
use App\Support\BusinessDate;

/**
 * Takvim alanları (sıklık, aralık, başlangıç) güncellenemez; yalnızca
 * tutar, hesap, kategori, açıklama, bitiş tarihi, iptal günü ve durdurma.
 */
class UpdateRecurringRuleRequest extends StoreRecurringRuleRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'account_id' => ['sometimes', 'integer', $this->ownActiveAccount()],
            'category_id' => ['sometimes', 'integer', $this->usableCategory()],
            'type' => ['sometimes', 'in:income,expense'],
            'amount' => ['sometimes', ...$this->positiveAmount()],
            'amount_varies' => ['sometimes', 'boolean'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            /** Kuralın başlangıcından önce olamaz. */
            'end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$this->startDate()],
            /** İptal için son gün; null hatırlatmayı kaldırır. */
            'cancel_by' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.BusinessDate::todayString(), 'before_or_equal:'.now()->addYears(5)->toDateString()],
            'paused' => ['sometimes', 'boolean'],
        ];
    }

    private function startDate(): string
    {
        $rule = RecurringRule::find($this->route('recurring_rule'));

        return $rule?->start_date->toDateString() ?? '1970-01-01';
    }
}
