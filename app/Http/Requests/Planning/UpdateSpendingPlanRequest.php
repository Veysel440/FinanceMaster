<?php

namespace App\Http\Requests\Planning;

use App\Domain\Money\Currency;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\PlanningAccountRules;
use App\Models\SpendingPlanSetting;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Harcama planı tercihleri. Gönderilmeyen alan değişmez. */
class UpdateSpendingPlanRequest extends FormRequest
{
    use MoneyRules;
    use PlanningAccountRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $today = BusinessDate::today();

        return [
            'currency' => ['required', 'string', Rule::in(Currency::codes())],
            /** Sonraki gelir günü nereden gelir: kendiliğinden, elle tarih, seçilen düzenli gelir, sabit süre. */
            'source' => ['sometimes', 'required', 'string', Rule::in(SpendingPlanSetting::SOURCES)],
            'payday' => ['nullable', 'required_if:source,date', 'exclude_unless:source,date', 'date_format:Y-m-d', 'after:'.$today->toDateString(), 'before_or_equal:'.$today->addDays(SpendingPlanSetting::MAX_DAYS)->toDateString()],
            'recurring_rule_id' => ['nullable', 'required_if:source,rule', 'exclude_unless:source,rule', 'integer', Rule::exists('recurring_rules', 'id')
                ->where('user_id', $this->user()->id)->where('type', 'income')->where('currency', is_string($this->input('currency')) ? $this->input('currency') : '')],
            'period_days' => ['nullable', 'required_if:source,period', 'exclude_unless:source,period', 'integer', 'min:1', 'max:'.SpendingPlanSetting::MAX_DAYS],
            /** Hesapta her zaman kalması istenen en düşük tutar. */
            'reserve' => ['sometimes', 'nullable', ...$this->nonNegativeAmount()],
            /** Otomatik birikim planı dışında, bu dönemde ayrılacak tutar. */
            'savings' => ['sometimes', 'nullable', ...$this->nonNegativeAmount()],
            /** Harcamaların yapıldığı hesaplar; boş liste varsayılana (banka ve nakit) döner. */
            'account_ids' => ['sometimes', 'array', 'max:100'],
            'account_ids.*' => $this->planningAccount(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'payday.required_if' => __('plan.settings.paydayRequired'),
            'recurring_rule_id.required_if' => __('plan.settings.ruleRequired'),
            'period_days.required_if' => __('plan.settings.periodRequired'),
        ];
    }
}
