<?php

namespace App\Http\Requests\Web;

use App\Domain\Stocks\PriceLevels;
use App\Http\Requests\Concerns\ConfirmsPrice;
use App\Http\Requests\Concerns\TradeRules;
use App\Http\Support\DecimalInput;
use App\Models\StockTrade;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Hissenin destek, direnç, hedef ve zarar durdur fiyatları (ADR 0080); boş bırakılan silinir. */
class SaveStockLevelsForm extends FormRequest
{
    use ConfirmsPrice;
    use TradeRules;

    public function authorize(): bool
    {
        abort_unless(config('stocks.enabled'), 404);

        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (PriceLevels::NAMES as $name) {
            $this->merge([$name => DecimalInput::normalize($this->input($name), app()->getLocale())]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_fill_keys(PriceLevels::NAMES, $this->stockPrice('nullable'));
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if (! StockTrade::where('user_id', $this->user()->id)->where('stock_id', (int) $this->route('stock'))->exists()) {
                $validator->errors()->add('form', __('stocks.error.levels.record'));
            }
            foreach (['resistance' => 'support', 'target' => 'stop_loss'] as $above => $below) {
                if ($this->filled($above) && $this->filled($below) && $this->scaled($above) <= $this->scaled($below)) {
                    $validator->errors()->add($above, __('stocks.error.levels.'.$above));
                }
            }
        }];
    }

    /** @return array<string, int|null> */
    public function prices(): array
    {
        $prices = [];
        foreach (PriceLevels::NAMES as $name) {
            $prices[$name] = $this->filled($name) ? $this->scaled($name) : null;
        }

        return $prices;
    }

    public function attributes(): array
    {
        return (array) __('stocks.levels.names');
    }

    public function messages(): array
    {
        return ['*.regex' => __('stocks.error.price')];
    }
}
