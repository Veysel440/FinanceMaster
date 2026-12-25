<?php

namespace App\Http\Requests\Web;

use App\Models\Stock;
use App\Services\Stocks\StockSearch;
use Illuminate\Foundation\Http\FormRequest;

/** Listede henüz olmayan hissenin kodu (ADR 0077). Ad alınmaz: satır herkese ortaktır. */
class StoreStockForm extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(config('stocks.enabled'), 404);

        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => StockSearch::fold($this->input('code'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['code' => ['bail', 'required', 'string', 'regex:'.Stock::CODE]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.*' => __('stocks.add.invalid')];
    }
}
