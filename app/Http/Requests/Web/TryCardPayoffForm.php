<?php

namespace App\Http\Requests\Web;

use App\Domain\Card\CardRules;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/**
 * "Borçtan çıkış planı" denemesi (ADR 0084). Veritabanına yazılmaz; tutarlar adreste
 * görünmesin diye son deneme oturumda durur (ADR 0042 ile aynı yol).
 *
 * @phpstan-type Stored array{monthly: int, rates: array<int, int>}
 */
class TryCardPayoffForm extends FormRequest
{
    use MoneyRules, NormalizesLocalAmounts;

    private const SESSION_KEY = 'card_payoff_trial';

    /** @var array<int, string>|null */
    private ?array $cards = null;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['monthly' => $this->positiveAmount()];
        foreach (array_keys($this->cards()) as $id) {
            $rules["rate_$id"] = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.intdiv(CardRules::MAX_RATE, 100)];
        }

        return $rules;
    }

    public function attributes(): array
    {
        $names = ['monthly' => __('cards.payoff.monthly')];
        foreach ($this->cards() as $id => $name) {
            $names["rate_$id"] = __('cards.payoff.rateOf', ['name' => $name]);
        }

        return $names;
    }

    public function remember(): void
    {
        $rates = [];
        foreach (array_keys($this->cards()) as $id) {
            if ($this->filled("rate_$id")) {
                // İki ondalıklı yüzde, kuruş gibi: "3,58" → 358.
                $rates[$id] = Money::parseMinor((string) $this->validated("rate_$id"));
            }
        }
        $this->session()->put(self::SESSION_KEY, ['monthly' => Money::parseMinor((string) $this->validated('monthly')), 'rates' => $rates]);
    }

    /** @return Stored|null */
    public static function stored(Request $request): ?array
    {
        return $request->session()->get(self::SESSION_KEY);
    }

    protected function localAmountFields(): array
    {
        return ['monthly', ...array_map(fn (int $id) => "rate_$id", array_keys($this->cards()))];
    }

    /** @return array<int, string> Kullanıcının etkin kredi kartları: kimlik → ad. */
    private function cards(): array
    {
        return $this->cards ??= Account::where('user_id', $this->user()?->id)->active()->where('type', Account::CREDIT_CARD)->pluck('name', 'id')->all();
    }
}
