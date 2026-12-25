<?php

namespace App\Http\Requests\Web;

use App\Domain\Market\DecimalText;
use App\Http\Requests\Concerns\ConfirmsPrice;
use App\Http\Requests\Concerns\TradeRules;
use App\Http\Support\DecimalInput;
use App\Services\Stocks\StockPortfolio;
use App\Services\Stocks\StockTrades;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Bir günün elle yazılan hisse fiyatları (ADR 0078); boş bırakılan hisse değişmez. */
class SaveStockPricesForm extends FormRequest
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
        $prices = $this->input('prices');
        if (is_array($prices)) {
            $this->merge(['prices' => array_map(fn (mixed $p) => DecimalInput::normalize($p, app()->getLocale()), $prices)]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
            'prices' => ['required', 'array', 'max:1000'],
            'prices.*' => $this->stockPrice('nullable'),
        ];
    }

    /** @return list<Closure> */
    public function after(StockPortfolio $portfolio): array
    {
        return [function (Validator $validator) use ($portfolio) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $prices = $this->prices();
            if ($prices === []) {
                $validator->errors()->add('form', __('stocks.error.noPrice'));

                return;
            }
            $only = count($prices) === 1 ? array_key_first($prices) : null;
            $last = $portfolio->lastPrices((int) $this->user()->id, (string) $this->input('day'), $only, overwriting: true);
            foreach ($prices as $id => $price) {
                $this->askAboutJump($validator, "prices.{$id}", $price, StockTrades::jump($price, $last[$id] ?? null), $this->input("confirm.{$id}"));
            }
        }];
    }

    /** @return array<int, int> Hisse → TL'nin on binde biri. */
    public function prices(): array
    {
        $prices = [];
        foreach ((array) $this->input('prices') as $id => $price) {
            if (is_string($price) && $price !== '') {
                $prices[(int) $id] = (int) DecimalText::toScaled($price, 4);
            }
        }

        return $prices;
    }

    public function attributes(): array
    {
        return ['day' => __('stocks.prices.day'), 'prices.*' => __('stocks.form.price')];
    }

    public function messages(): array
    {
        return ['prices.*.regex' => __('stocks.error.price')];
    }
}
