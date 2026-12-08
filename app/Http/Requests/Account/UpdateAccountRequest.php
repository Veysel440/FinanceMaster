<?php

namespace App\Http\Requests\Account;

use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Account;
use App\Models\InstallmentPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Para birimi değiştirilemez: geçmiş hareketler o birimde kayıtlı. */
class UpdateAccountRequest extends FormRequest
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
            'name' => [
                'sometimes', 'required', 'string', 'max:60',
                Rule::unique('accounts')->where('user_id', $this->user()->id)->ignore((int) $this->route('account')),
            ],
            'type' => ['sometimes', 'required', Rule::in(Account::TYPES)],
            'opening_balance' => ['sometimes', 'required', ...$this->signedAmount()],
            'currency' => ['prohibited'],
            /** Yalnızca kredi kartında: hesap kesim günü (1–28). */
            'statement_day' => ['nullable', 'integer', 'min:1', 'max:28'],
            /** Yalnızca kredi kartında: son ödeme, kesimden kaç gün sonra (varsayılan 10). */
            'payment_due_days' => ['nullable', 'integer', 'min:1', 'max:31'],
            /** Yalnızca kredi kartında: kart limiti. */
            'credit_limit' => ['nullable', ...$this->nonNegativeAmount()],
            /** Kartın son 4 hanesi (her hesap türünde; banka kartı da olabilir). SMS'teki "****1234" bu alanla eşleşir. */
            'card_last_four' => ['nullable', 'string', 'regex:/^[0-9]{4}$/'],
        ];
    }

    /** Etkin taksiti olan kart başka hesap türüne çevrilemez: taksitler karta bağlı. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $type = $this->input('type');
            if ($type === null || $type === Account::CREDIT_CARD) {
                return;
            }
            $hasPlans = InstallmentPlan::where('account_id', (int) $this->route('account'))
                ->where('user_id', $this->user()->id)
                ->where('status', InstallmentPlan::ACTIVE)
                ->exists();
            if ($hasPlans) {
                $validator->errors()->add('type', 'Etkin taksiti olan kartın türü değiştirilemez.');
            }
        }];
    }
}
