<?php

namespace App\Http\Requests\Planning;

use App\Domain\Money\Currency;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\PlanningAccountRules;
use App\Models\EmergencyFundSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Acil durum fonu tercihleri. Gönderilmeyen alan değişmez. */
class UpdateEmergencyFundRequest extends FormRequest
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
        return [
            'currency' => ['required', 'string', Rule::in(Currency::codes())],
            /** Fonun kaç aylık gideri karşılaması isteniyor? */
            'target_months' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.EmergencyFundSetting::MAX_MONTHS],
            /** Aylık zorunlu gider; null ise kayıtlardan hesaplanır. */
            'monthly_expense' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.self::MAX_AMOUNT],
            /** Her ay eklenecek tutar; null ise otomatik birikim planlarından. */
            'monthly_contribution' => ['sometimes', 'nullable', ...$this->nonNegativeAmount()],
            /** Uygulamada hesabı olmayan, hemen kullanılabilecek birikim. */
            'other_savings' => ['sometimes', 'nullable', ...$this->nonNegativeAmount()],
            /** Fonun durduğu hesaplar; boş liste varsayılana (birikim hesapları) döner. */
            'account_ids' => ['sometimes', 'array', 'max:100'],
            'account_ids.*' => $this->planningAccount(),
            /** Fona sayılacak portföy varlıkları (yalnızca TRY); fiyatları yaklaşıktır. */
            'assets' => ['sometimes', 'array', 'max:20'],
            'assets.*' => ['string', 'distinct', Rule::exists('portfolio_trades', 'symbol')->where('user_id', $this->user()->id)],
        ];
    }
}
