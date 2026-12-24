<?php

namespace App\Http\Requests\Account;

use App\Domain\Card\CycleRule;
use App\Domain\Card\DueShift;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Para birimi değiştirilemez: geçmiş hareketler o birimde kayıtlı. Tür değişikliğini AccountService kilit altında denetler. */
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
            /** Yalnızca kredi kartında: hesap kesim günü (1–31); kısa ayda ayın son günü. Değişiklik bugünden itibaren geçerlidir. */
            'statement_day' => ['nullable', 'integer', 'min:1', 'max:'.CycleRule::MAX_STATEMENT_DAY],
            /** Yalnızca kredi kartında: son ödeme, kesimden kaç gün sonra (varsayılan 10). */
            'payment_due_days' => ['nullable', 'integer', 'min:1', 'max:31'],
            /** Yalnızca kredi kartında: son ödeme günü hafta sonuna ya da resmî tatile gelirse kaymaz (`none`, varsayılan) ya da sonraki iş gününe kayar (`after`). */
            'due_shift' => ['nullable', Rule::enum(DueShift::class)],
            /** Yalnızca kredi kartında: kart limiti. */
            'credit_limit' => ['nullable', ...$this->nonNegativeAmount()],
            /** Kartın son 4 hanesi (her hesap türünde; banka kartı da olabilir). SMS'teki "****1234" bu alanla eşleşir. */
            'card_last_four' => ['nullable', 'string', 'regex:/^[0-9]{4}$/'],
        ];
    }
}
