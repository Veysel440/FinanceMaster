<?php

namespace App\Http\Requests\Card;

use App\Domain\Card\CardRules;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;

/** "Borçtan çıkış planı" denemesi (ADR 0084). Veritabanına yazılmaz. */
class CardPayoffRequest extends FormRequest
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
            /** Bütün kartlara ayda ödenecek toplam tutar, TL. */
            'monthly' => $this->positiveAmount(),
            /** Kartın bilinen faizi; verilmeyen kartta izin verilen en yüksek oran kullanılır. */
            'rates' => ['sometimes', 'array', 'max:50'],
            'rates.*.account_id' => ['required', 'integer', 'distinct', $this->ownActiveAccount()->where('type', Account::CREDIT_CARD)],
            /** Aylık akdi faiz, yüzde: "3.58". */
            'rates.*.rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.intdiv(CardRules::MAX_RATE, 100)],
        ];
    }

    public function attributes(): array
    {
        return ['monthly' => __('cards.payoff.monthly'), 'rates.*.rate' => __('cards.payoff.rate_field')];
    }

    /** @return array{monthly: int, rates: array<int, int>} Kuruş; kart → on binde bir. */
    public function plan(): array
    {
        $data = $this->validated();
        $rates = [];
        foreach ($data['rates'] ?? [] as $row) {
            // İki ondalıklı yüzde, kuruş gibi: "3.58" → 358.
            $rates[(int) $row['account_id']] = Money::parseMinor((string) $row['rate']);
        }

        return ['monthly' => Money::parseMinor((string) $data['monthly']), 'rates' => $rates];
    }
}
