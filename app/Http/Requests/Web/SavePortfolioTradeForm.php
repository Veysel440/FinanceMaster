<?php

namespace App\Http\Requests\Web;

use App\Domain\Market\DecimalText;
use App\Domain\Market\MarketSymbol;
use App\Domain\Money\Money;
use App\Domain\Portfolio\Trade;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Support\AmountInput;
use App\Http\Support\DecimalInput;
use App\Models\Account;
use App\Models\PortfolioTrade;
use App\Services\Portfolio\PortfolioTrades;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Altın ya da döviz alışı/satışı. Fiyat boşsa o günün kayıtlı fiyatı yazılır. */
class SavePortfolioTradeForm extends FormRequest
{
    use MoneyRules;

    public const EARLIEST = '2000-01-01';

    /** Bir kaydın en büyük tutarı (MoneyRules::MAX_AMOUNT), kuruş. */
    private const MAX_MINOR = 99_999_999_999;

    private int $price = 0;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $locale = app()->getLocale();
        $this->merge([
            'quantity' => DecimalInput::normalize($this->input('quantity'), $locale),
            'price' => DecimalInput::normalize($this->input('price'), $locale),
            'fee' => AmountInput::normalize($this->input('fee')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $symbol = $this->symbol();
        $whole = $symbol?->isCurrency() ? '\d{1,7}' : '\d{1,6}';

        return [
            'side' => ['required', Rule::in(PortfolioTrade::SIDES)],
            'symbol' => ['required', Rule::enum(MarketSymbol::class)],
            'quantity' => ['bail', 'required', 'string', 'regex:/^'.$whole.($symbol?->isCoin() ? '' : '(\.\d{1,4})?').'$/D', $this->positive()],
            'price' => ['bail', 'nullable', 'string', 'regex:/^\d{1,8}(\.\d{1,4})?$/D', $this->positive()],
            'fee' => ['nullable', ...$this->nonNegativeAmount()],
            'traded_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
            'account_id' => ['bail', 'nullable', 'integer', $this->ownTlAccount()],
            'note' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return list<Closure> */
    public function after(PortfolioTrades $trades): array
    {
        return [function (Validator $validator) use ($trades) {
            $symbol = $this->symbol();
            if ($validator->errors()->isNotEmpty() || $symbol === null) {
                return;
            }
            $sell = $this->input('side') === 'sell';
            $price = $this->filled('price')
                ? $this->scaled('price')
                : $trades->suggestedPrice($symbol, $sell, (string) $this->input('traded_on'));
            if ($price === null) {
                $validator->errors()->add('price', __('portfolio.error.noPrice'));

                return;
            }

            $this->price = $price;
            $trade = new Trade(0, $sell, '', $this->scaled('quantity'), $price, $this->feeMinor());
            if ($trade->gross() < 1 || $trade->gross() > self::MAX_MINOR) {
                $validator->errors()->add('quantity', __('portfolio.error.total'));
            } elseif ($sell && $trade->cash() < 1) {
                $validator->errors()->add('fee', __('portfolio.error.fee'));
            }
        }];
    }

    /** @return array{symbol: MarketSymbol, side: string, traded_on: string, quantity: int, price: int, fee_minor: int, note: string|null} */
    public function trade(): array
    {
        return [
            'symbol' => MarketSymbol::from((string) $this->validated('symbol')),
            'side' => (string) $this->validated('side'),
            'traded_on' => (string) $this->validated('traded_on'),
            'quantity' => $this->scaled('quantity'),
            'price' => $this->price,
            'fee_minor' => $this->feeMinor(),
            'note' => $this->validated('note'),
        ];
    }

    public function accountId(): ?int
    {
        $id = $this->validated('account_id');

        return $id === null ? null : (int) $id;
    }

    public function attributes(): array
    {
        return [
            'side' => __('portfolio.form.side'), 'symbol' => __('portfolio.form.symbol'), 'quantity' => __('portfolio.form.quantity'),
            'price' => __('portfolio.form.price'), 'fee' => __('portfolio.form.fee'), 'traded_on' => __('portfolio.form.date'),
            'account_id' => __('portfolio.form.account'), 'note' => __('portfolio.form.note'),
        ];
    }

    public function messages(): array
    {
        return [
            'quantity.regex' => __($this->symbol()?->isCoin() ? 'portfolio.error.whole' : 'portfolio.error.number'),
            'price.regex' => __('portfolio.error.number'),
        ];
    }

    private function symbol(): ?MarketSymbol
    {
        $value = $this->input('symbol');

        return is_string($value) ? MarketSymbol::tryFrom($value) : null;
    }

    private function scaled(string $field): int
    {
        return (int) DecimalText::toScaled((string) $this->input($field), 4);
    }

    private function feeMinor(): int
    {
        return $this->filled('fee') ? Money::parseMinor((string) $this->input('fee')) : 0;
    }

    private function positive(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (DecimalText::toScaled($value, 4) < 1) {
                $fail(__('portfolio.error.positive'));
            }
        };
    }

    /**
     * Kullanıcının TL hesabı (kart değil). Düzenlemede, kayda zaten bağlı hesap
     * arşivlenmiş olsa da seçili kalabilir; para kısmı değişirse servis reddeder.
     */
    private function ownTlAccount(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $account = Account::where('user_id', $this->user()->id)->whereKey((int) $value)->first();
            if ($account === null || ! PortfolioTrades::accepts($account)
                || ($account->isArchived() && $this->linkedAccountId() !== $account->id)) {
                $fail(__('portfolio.error.account'));
            }
        };
    }

    private function linkedAccountId(): ?int
    {
        return PortfolioTrade::with('transfer')->where('user_id', $this->user()->id)
            ->whereKey((int) $this->route('trade'))->first()?->accountId();
    }
}
