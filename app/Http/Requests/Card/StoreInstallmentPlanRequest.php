<?php

namespace App\Http\Requests\Card;

use App\Domain\Card\InstallmentSchedule;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Account;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInstallmentPlanRequest extends FormRequest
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
            /** Kullanıcının etkin kredi kartı. */
            'account_id' => ['required', 'integer', $this->ownActiveAccount()->where('type', Account::CREDIT_CARD)],
            'category_id' => [
                'required', 'integer',
                Rule::exists('categories', 'id')->where(function ($query) {
                    $query->where('user_id', $this->user()->id)->orWhere('is_default', true);
                }),
            ],
            /** Alışverişin toplam tutarı. */
            'amount' => $this->positiveAmount(),
            'installment_count' => ['required', 'integer', 'min:'.InstallmentSchedule::MIN_COUNT, 'max:'.InstallmentSchedule::MAX_COUNT],
            /** Alışveriş günü; gelecekte olamaz, en fazla üç yıl geriye gider. */
            'purchase_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::todayString(), 'after_or_equal:'.BusinessDate::today()->subYears(3)->toDateString()],
            'description' => ['nullable', 'string', 'max:200', 'not_regex:/[\x00-\x1F\x7F]/u'],
            /**
             * Plan açılmadan önce ekstreye yansımış ve zaten kaydedilmiş taksit
             * sayısı (eski bir alışverişi sonradan girerken). Bunlar yeniden yazılmaz.
             */
            'already_charged' => ['nullable', 'integer', 'min:0', 'lt:installment_count'],
        ];
    }
}
