<?php

namespace App\Http\Requests\Recurring;

use App\Http\Requests\Concerns\MoneyRules;
use App\Models\RecurringRule;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class StoreRecurringRuleRequest extends FormRequest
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
            'account_id' => ['required', 'integer', $this->ownActiveAccount()],
            'category_id' => ['required', 'integer', $this->usableCategory()],
            /** Yazılan işlemlerin bağlanacağı proje: yalnızca projenin günlerine düşen tekrar bağlanır. Değişirse eski işlemler değişmez. */
            'project_id' => ['sometimes', 'nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $this->user()->id)],
            'type' => ['required', 'in:income,expense'],
            'amount' => $this->positiveAmount(),
            /** Tutarı her dönem değişen fatura: işlem yazılmaz, günü gelen tekrar gerçek tutarı bekler. `amount` ilk tahmindir. */
            'amount_varies' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:255'],
            /** Haftalık, aylık ya da yıllık. */
            'frequency' => ['required', Rule::in(RecurringRule::FREQUENCIES)],
            /** Her kaç birimde bir (2 + monthly = iki ayda bir). */
            'interval' => ['sometimes', 'integer', 'min:1', 'max:52'],
            /** İlk tekrar. En fazla bir yıl geriye gidebilir; geçmişteki tekrarlar hemen yazılır. */
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now()->subYear()->toDateString(), 'before_or_equal:'.now()->addYears(5)->toDateString()],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            /** İptal için son gün (deneme bitişi, yenileme öncesi). Önceden hatırlatılır; kural kendiliğinden durmaz. */
            'cancel_by' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.BusinessDate::todayString(), 'before_or_equal:'.now()->addYears(5)->toDateString()],
        ];
    }

    protected function usableCategory(): Exists
    {
        return Rule::exists('categories', 'id')->where(function ($query) {
            $query->where('user_id', $this->user()->id)->orWhere('is_default', true);
        });
    }
}
