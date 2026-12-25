<?php

namespace App\Http\Requests\Concerns;

use App\Domain\Stocks\LastPrice;
use App\View\MarketRateText;
use App\View\MoneyFormatter;
use App\View\Privacy;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/** Hisse fiyatı alanı: biçimi ve kaydedilmemiş bölünmeyi yakalayan soru (ADR 0078). */
trait ConfirmsPrice
{
    /** @return list<mixed> En çok 999.999,9999 TL. */
    protected function stockPrice(string $presence): array
    {
        return ['bail', $presence, 'string', 'regex:/^\d{1,6}(\.\d{1,4})?$/D', $this->positive()];
    }

    /**
     * Onay, yazılan fiyatın kendisini taşır: fiyat değişirse yeniden sorulur.
     *
     * @param  LastPrice|null  $last  Fiyat bundan belirgin sapıyorsa; sapmıyorsa null.
     */
    protected function askAboutJump(Validator $validator, string $field, int $price, ?LastPrice $last, mixed $confirmed): void
    {
        if ($last === null || $confirmed === (string) $price) {
            return;
        }
        $locale = app()->getLocale();
        $validator->errors()->add($field, __('stocks.error.jump', [
            // Yazılan fiyat kişiseldir; gizlilik modunda hata metninde de görünmez.
            'price' => Privacy::enabled() ? MoneyFormatter::format(0, 'TRY', $locale, masked: true) : MarketRateText::price($last->price(), $locale),
            'date' => CarbonImmutable::parse($last->day)->locale($locale)->translatedFormat('j F Y'),
        ]));
        // Form, onay kutusunu yalnızca bu soru sorulduğunda gösterir.
        $this->session()->flash('confirm.'.$field, (string) $price);
    }
}
