<?php

namespace App\Http\Requests\Portfolio;

use App\Domain\Market\MarketSymbol;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPortfolioTradeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Yalnızca bu varlığın kayıtları. */
            'symbol' => ['nullable', Rule::enum(MarketSymbol::class)],
        ];
    }
}
