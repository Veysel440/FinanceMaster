<?php

namespace App\Http\Requests\Portfolio;

use App\Domain\Market\DecimalText;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\View\AssetText;

/**
 * Gönderilmeyen alan değişmez: kurallar kaydın bütününe uygulanır. Eksik alan
 * boş sayılsaydı fiyat o günkü piyasaya döner, bağlı hesabın parası sessizce
 * geri giderdi.
 */
class UpdatePortfolioTradeRequest extends StorePortfolioTradeRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_map(fn (array $rules) => ['sometimes', ...$rules], parent::rules());
    }

    protected function prepareForValidation(): void
    {
        // Başkasının kaydı da "yok" görünür; eksik alan hatası varlığını ele vermesin.
        $trade = $this->editedTrade() ?? abort(404);

        $this->mergeIfMissing([
            'side' => $trade->side,
            'symbol' => $trade->symbol->value,
            'quantity' => AssetText::decimal($trade->quantity, 'en', grouped: false),
            'price' => DecimalText::fromScaled($trade->price, 4),
            'fee' => Money::ofMinor($trade->fee_minor, Currency::TRY)->toDecimal(),
            'traded_on' => $trade->traded_on->toDateString(),
            'account_id' => $trade->accountId(),
            'note' => $trade->note,
        ]);
    }
}
