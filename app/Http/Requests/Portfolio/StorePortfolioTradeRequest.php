<?php

namespace App\Http\Requests\Portfolio;

use App\Domain\Market\DecimalText;
use App\Domain\Market\MarketSymbol;
use App\Domain\Money\Money;
use App\Domain\Portfolio\Trade;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Account;
use App\Models\PortfolioTrade;
use App\Services\Portfolio\PortfolioTrades;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Altın ya da döviz alışı/satışı (ADR 0040). Fiyat boşsa o günün kayıtlı fiyatı yazılır. */
class StorePortfolioTradeRequest extends FormRequest
{
    use MoneyRules;

    public const EARLIEST = '2000-01-01';

    /** Bir kaydın en büyük tutarı (MoneyRules::MAX_AMOUNT), kuruş. */
    private const MAX_MINOR = 99_999_999_999;

    private int $price = 0;

    /** @var array{day: string, price: int}|null Fiyat boş bırakıldıysa kullanılan. */
    private ?array $suggested = null;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'side' => ['required', Rule::in(PortfolioTrade::SIDES)],
            'symbol' => ['required', Rule::enum(MarketSymbol::class)],
            /** Ondalık metin ("12.5"): gram, adet (çeyrek, yarım, tam, cumhuriyet; tam sayı) ya da döviz tutarı. En çok 4 ondalık. */
            'quantity' => ['bail', 'required', 'string', $this->quantityPattern(), $this->positive()],
            /**
             * TL birim fiyatı, ondalık metin ("5123.4567"), en çok 4 ondalık. Boşsa bugün için güncel
             * fiyat, geçmiş gün için o günün kayıtlı alış fiyatı yazılır ve yanıtta `suggested_price`
             * ile bildirilir. Güncel ya da kayıtlı fiyat yoksa zorunludur; eski fiyat kullanılmaz.
             */
            'price' => ['bail', 'nullable', 'string', 'regex:/^\d{1,8}(\.\d{1,4})?$/D', $this->positive()],
            /** İşçilik ya da komisyon, TL. */
            'fee' => ['nullable', ...$this->nonNegativeAmount()],
            /** Gelecekte olamaz. */
            'traded_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
            /** Verilirse para bu TL hesabından çıkar ya da bu hesaba girer; gelir ve gider sayılmaz. Kredi kartı olamaz. */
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
            if (! $this->filled('price')) {
                $this->suggested = $trades->suggestedPrice($symbol, $sell, (string) $this->input('traded_on'));
            }
            $price = $this->filled('price') ? $this->scaled('price') : ($this->suggested['price'] ?? null);
            if ($price === null) {
                $validator->errors()->add('price', __('portfolio.error.'.($this->input('traded_on') === BusinessDate::todayString() ? 'stalePrice' : 'noPrice')));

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

    /** @return array{day: string, price: int}|null Fiyatı kullanıcı yazmadıysa kullanılan fiyat ve günü. */
    public function suggestedPrice(): ?array
    {
        return $this->suggested;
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

    private function quantityPattern(): string
    {
        $symbol = $this->symbol();

        return 'regex:/^'.($symbol?->isCurrency() ? '\d{1,7}' : '\d{1,6}').($symbol?->isCoin() ? '' : '(\.\d{1,4})?').'$/D';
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
                || ($account->isArchived() && $this->editedTrade()?->accountId() !== $account->id)) {
                $fail(__('portfolio.error.account'));
            }
        };
    }

    protected function editedTrade(): ?PortfolioTrade
    {
        return PortfolioTrade::with('transfer')->where('user_id', $this->user()->id)->whereKey((int) $this->route('trade'))->first();
    }
}
