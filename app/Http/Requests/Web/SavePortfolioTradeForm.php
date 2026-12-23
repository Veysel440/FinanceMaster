<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Portfolio\StorePortfolioTradeRequest;
use App\Http\Support\AmountInput;
use App\Http\Support\DecimalInput;
use App\View\MarketRateText;
use Carbon\CarbonImmutable;

/** Alış/satış formu: API kuralları, yerel sayı yazımıyla. */
class SavePortfolioTradeForm extends StorePortfolioTradeRequest
{
    protected function prepareForValidation(): void
    {
        $locale = app()->getLocale();
        $this->merge([
            'quantity' => DecimalInput::normalize($this->input('quantity'), $locale),
            'price' => DecimalInput::normalize($this->input('price'), $locale),
            'fee' => AmountInput::normalize($this->input('fee')),
        ]);
    }

    /** Fiyatı kullanıcı yazmadıysa kullanılan fiyatı ve gününü söyler. */
    public function priceNote(): string
    {
        $suggested = $this->suggestedPrice();

        return $suggested === null ? '' : ' '.__('portfolio.toast.price', [
            'price' => MarketRateText::price($suggested['price'], app()->getLocale()),
            'date' => CarbonImmutable::parse($suggested['day'])->locale(app()->getLocale())->translatedFormat('j F Y'),
        ]);
    }
}
