<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Domain\Portfolio\Trade;
use App\Http\Requests\Concerns\ConfirmsPrice;
use App\Http\Requests\Concerns\TradeRules;
use App\Http\Support\AmountInput;
use App\Http\Support\DecimalInput;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Risk ve kaldıraç hesabı (ADR 0080). Veritabanına yazmaz; tutarlar adreste
 * görünmesin diye son hesap, taksit denemesindeki gibi oturumda durur.
 *
 * @phpstan-type Risk array{entry: int, stop: int, target: int|null, quantity: int}
 * @phpstan-type Leverage array{own: int, credit: int}
 */
class TryStockRiskForm extends FormRequest
{
    use ConfirmsPrice;
    use TradeRules;

    public const RISK = 'risk';

    public const LEVERAGE = 'kaldirac';

    private const SESSION_KEY = 'stock_risk.';

    public function authorize(): bool
    {
        abort_unless(config('stocks.enabled'), 404);

        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $locale = app()->getLocale();
        foreach (['entry', 'stop', 'goal', 'quantity'] as $field) {
            $this->merge([$field => DecimalInput::normalize($this->input($field), $locale)]);
        }
        $this->merge(['own' => AmountInput::normalize($this->input('own')), 'credit' => AmountInput::normalize($this->input('credit'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['kind' => ['required', Rule::in([self::RISK, self::LEVERAGE])]];

        return $this->input('kind') === self::LEVERAGE ? $rules + ['own' => $this->positiveAmount(), 'credit' => $this->positiveAmount()] : $rules + [
            'entry' => $this->stockPrice('required'),
            'stop' => $this->stockPrice('required'),
            'goal' => $this->stockPrice('nullable'),
            'quantity' => ['bail', 'required', 'string', 'regex:/^\d{1,8}(\.\d{1,4})?$/D', $this->positive()],
        ];
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || $this->input('kind') !== self::RISK) {
                return;
            }
            if ($this->scaled('stop') >= $this->scaled('entry')) {
                $validator->errors()->add('stop', __('stocks.risk.error.stop'));
            }
            if ($this->filled('goal') && $this->scaled('goal') <= $this->scaled('entry')) {
                $validator->errors()->add('goal', __('stocks.risk.error.goal'));
            }
            if (Trade::worth($this->scaled('quantity'), max($this->scaled('entry'), $this->scaled('goal'))) > self::MAX_MINOR) {
                $validator->errors()->add('quantity', __('portfolio.error.total'));
            }
        }];
    }

    /** Doğrulanmış hesabı oturuma yazar; öteki formun son hesabı kalır. */
    public function remember(): void
    {
        $kind = (string) $this->validated('kind');
        $this->session()->put(self::SESSION_KEY.$kind, $kind === self::LEVERAGE
            ? ['own' => Money::parseMinor((string) $this->validated('own')), 'credit' => Money::parseMinor((string) $this->validated('credit'))]
            : ['entry' => $this->scaled('entry'), 'stop' => $this->scaled('stop'), 'target' => $this->filled('goal') ? $this->scaled('goal') : null, 'quantity' => $this->scaled('quantity')]);
    }

    /** @return array{risk: Risk|null, leverage: Leverage|null} */
    public static function stored(Request $request): array
    {
        return ['risk' => $request->session()->get(self::SESSION_KEY.self::RISK), 'leverage' => $request->session()->get(self::SESSION_KEY.self::LEVERAGE)];
    }

    public function attributes(): array
    {
        return (array) __('stocks.risk.fields');
    }

    public function messages(): array
    {
        return ['quantity.regex' => __('stocks.error.quantity'), 'entry.regex' => __('stocks.error.price'), 'stop.regex' => __('stocks.error.price'), 'goal.regex' => __('stocks.error.price')];
    }
}
