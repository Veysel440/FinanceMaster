<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Domain\Portfolio\Trade;
use App\Http\Requests\Concerns\ConfirmsPrice;
use App\Http\Requests\Concerns\TradeRules;
use App\Http\Support\AmountInput;
use App\Http\Support\DecimalInput;
use App\Models\StockTrade;
use App\Services\Stocks\StockPortfolio;
use App\Services\Stocks\StockTrades;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Hisse açılışı, alışı ya da satışı (ADR 0078). Düzenlemede tür değişmez. */
class SaveStockTradeForm extends FormRequest
{
    use ConfirmsPrice;
    use TradeRules;

    private ?StockTrade $edited = null;

    public function authorize(): bool
    {
        abort_unless(config('stocks.enabled'), 404);

        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->route('stockTrade') !== null) {
            // Başkasının kaydı da "yok" görünür.
            $this->edited = StockTrade::with('transfer')->where('user_id', $this->user()->id)->whereKey((int) $this->route('stockTrade'))->first() ?? abort(404);
        }
        $locale = app()->getLocale();
        $this->merge([
            'side' => $this->edited->side ?? $this->input('side'),
            'quantity' => DecimalInput::normalize($this->input('quantity'), $locale),
            'price' => DecimalInput::normalize($this->input('price'), $locale),
            'fee' => AmountInput::normalize($this->input('fee')),
            'cost' => AmountInput::normalize($this->input('cost')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $opening = $this->input('side') === StockTrade::OPENING;

        return [
            'side' => ['required', Rule::in(StockTrade::SIDES)],
            'quantity' => ['bail', 'required', 'string', 'regex:/^\d{1,8}(\.\d{1,4})?$/D', $this->positive()],
            'price' => $this->stockPrice('required'),
            'cost' => $opening ? $this->positiveAmount() : ['exclude'],
            'fee' => $opening ? ['exclude'] : ['nullable', ...$this->nonNegativeAmount()],
            'traded_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
            'account_id' => $opening ? ['exclude'] : ['bail', 'nullable', 'integer', $this->ownTlAccount(fn () => $this->edited?->accountId())],
            'note' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return list<Closure> */
    public function after(StockPortfolio $portfolio): array
    {
        return [function (Validator $validator) use ($portfolio) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $sell = $this->input('side') === 'sell';
            $day = (string) $this->input('traded_on');
            $price = $this->scaled('price');
            $trade = new Trade(0, $sell, '', $this->scaled('quantity'), $price, $this->feeMinor());
            if ($trade->gross() < 1 || $trade->gross() > self::MAX_MINOR) {
                $validator->errors()->add('quantity', __('portfolio.error.total'));

                return;
            }
            if ($sell && $trade->cash() < 1) {
                $validator->errors()->add('fee', __('portfolio.error.fee'));

                return;
            }
            // Fiyatı ve günü değişmeyen kayıt yeniden sorulmaz.
            if ($this->edited === null || $portfolio->priceOf($this->edited) !== $price || $this->edited->traded_on->toDateString() !== $day) {
                $stockId = $this->edited->stock_id ?? (int) $this->route('stock');
                $last = $portfolio->lastPrices((int) $this->user()->id, $day, $stockId, $this->edited?->id, $this->input('side') === StockTrade::OPENING)[$stockId] ?? null;
                $this->askAboutJump($validator, 'price', $price, StockTrades::jump($price, $last), $this->input('confirm_price'));
            }
        }];
    }

    /** @return array{side: 'opening'|'buy'|'sell', traded_on: string, quantity: int, price: int, cost_minor: int|null, fee_minor: int, note: string|null} */
    public function trade(): array
    {
        $side = StockTrade::SIDES[array_search($this->validated('side'), StockTrade::SIDES, true) ?: 0];

        return [
            'side' => $side,
            'traded_on' => (string) $this->validated('traded_on'),
            'quantity' => $this->scaled('quantity'),
            'price' => $this->scaled('price'),
            'cost_minor' => $side === StockTrade::OPENING ? Money::parseMinor((string) $this->validated('cost')) : null,
            'fee_minor' => $side === StockTrade::OPENING ? 0 : $this->feeMinor(),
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
            'quantity' => __('stocks.form.quantity'), 'price' => __('stocks.form.price'), 'cost' => __('stocks.form.cost'), 'fee' => __('stocks.form.fee'),
            'traded_on' => __('portfolio.form.date'), 'account_id' => __('portfolio.form.account'), 'note' => __('portfolio.form.note'),
        ];
    }

    public function messages(): array
    {
        return ['quantity.regex' => __('stocks.error.quantity'), 'price.regex' => __('stocks.error.price')];
    }
}
