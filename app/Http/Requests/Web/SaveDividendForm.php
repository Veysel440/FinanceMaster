<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Currency;
use App\Http\Requests\Concerns\TradeRules;
use App\Http\Support\AmountInput;
use App\Models\StockTrade;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Temettü (ADR 0081): ya yeni gelir ya da hesapta zaten kayıtlı gelir. */
class SaveDividendForm extends FormRequest
{
    use TradeRules;

    public function authorize(): bool
    {
        abort_unless(config('stocks.enabled'), 404);

        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['amount' => AmountInput::normalize($this->input('amount'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Kayıtlı gelir seçildiyse öteki alanlara bakılmaz: tutar ve gün ondadır.
        $new = $this->filled('income_transaction_id') ? 'exclude' : 'required';

        return [
            'income_transaction_id' => ['bail', 'nullable', 'integer', Rule::exists('transactions', 'id')->where('user_id', $this->user()->id)
                ->where('type', 'income')->where('currency', Currency::TRY->value)->whereNull('stock_id')],
            'amount' => [$new, ...array_slice($this->positiveAmount(), 1)],
            'date' => [$new, 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
            'account_id' => ['bail', $new, 'integer', $this->ownTlAccount(fn () => null)],
            'note' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if (! StockTrade::where('user_id', $this->user()->id)->where('stock_id', (int) $this->route('stock'))->exists()) {
                $validator->errors()->add('form', __('stocks.dividend.noRecord'));
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'income_transaction_id' => __('stocks.dividend.income'), 'amount' => __('stocks.dividend.amount'), 'date' => __('stocks.dividend.date'),
            'account_id' => __('portfolio.form.account'), 'note' => __('portfolio.form.note'),
        ];
    }
}
