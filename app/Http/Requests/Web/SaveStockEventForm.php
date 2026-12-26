<?php

namespace App\Http\Requests\Web;

use App\Domain\Market\DecimalText;
use App\Domain\Stocks\StockBook;
use App\Http\Requests\Concerns\ConfirmsPrice;
use App\Http\Requests\Concerns\TradeRules;
use App\Http\Support\DecimalInput;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Bölünme: bedelsiz, bedelli ve sermaye azaltımı (birleştirme), yüzde olarak (ADR 0078). */
class SaveStockEventForm extends FormRequest
{
    use ConfirmsPrice;
    use TradeRules;

    /** En çok 1 lota 1000 lot. */
    private const MAX_BONUS = 100_000;

    /** Kalan pay en az binde bir. */
    private const MAX_CUT = '99.9';

    /** Hak en çok bu kadar gün açık kalır; gerçekte haftalar sürer. */
    private const MAX_RIGHTS_DAYS = 180;

    public function authorize(): bool
    {
        abort_unless(config('stocks.enabled'), 404);

        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['bonus', 'cut', 'rights', 'rights_price'] as $field) {
            $value = $this->input($field);
            $this->merge([$field => DecimalInput::normalize(is_string($value) ? str_replace('%', '', $value) : $value, app()->getLocale())]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'split_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
            'bonus' => ['nullable', 'string', 'regex:/^\d{1,6}(\.\d{1,5})?$/D', 'numeric', 'max:'.self::MAX_BONUS],
            'cut' => ['nullable', 'string', 'regex:/^\d{1,2}(\.\d{1,5})?$/D', 'numeric', 'max:'.self::MAX_CUT],
            // Fiyatı ya da son günü yazılmış bedelli, oranı unutulunca sessizce atılmaz.
            'rights' => ['bail', 'required_with:rights_price,rights_until', 'nullable', 'string', 'regex:/^\d{1,6}(\.\d{1,5})?$/D', 'numeric', 'max:'.self::MAX_BONUS],
            'rights_price' => $this->stockPrice($this->filled('rights') ? 'required' : 'exclude'),
            'rights_until' => $this->filled('rights') ? ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:split_on'] : ['exclude'],
            'old_prices' => ['nullable', 'array', 'max:400'],
            'old_prices.*' => ['date_format:Y-m-d'],
            'confirm' => ['nullable', 'string'],
        ];
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($this->ratio('bonus') === 0 && $this->ratio('cut') === 0 && $this->ratio('rights') === 0) {
                $validator->errors()->add('bonus', __('stocks.error.noRatio'));
            }
            if ($this->filled('rights') && CarbonImmutable::parse((string) $this->input('split_on'))->addDays(self::MAX_RIGHTS_DAYS)->toDateString() < (string) $this->input('rights_until')) {
                $validator->errors()->add('rights_until', __('stocks.error.rightsUntil', ['days' => self::MAX_RIGHTS_DAYS]));
            }
        }];
    }

    /** @return array{split_on: string, merge_ratio: int|null, bonus_ratio: int|null, rights_ratio: int|null, rights_price: int|null, rights_until: string|null} */
    public function event(): array
    {
        $cut = $this->ratio('cut');
        $rights = $this->ratio('rights') ?: null;

        return [
            'split_on' => (string) $this->validated('split_on'),
            'merge_ratio' => $cut === 0 ? null : StockBook::RATIO - $cut,
            'bonus_ratio' => $this->ratio('bonus') ?: null,
            'rights_ratio' => $rights,
            'rights_price' => $rights === null ? null : $this->scaled('rights_price'),
            'rights_until' => $rights === null ? null : (string) $this->validated('rights_until'),
        ];
    }

    /**
     * Kullanıcının "bölünmeden önceki fiyat" diye işaretledikleri. Bu bölünme için henüz
     * sorulmadıysa null: işaretsiz bırakmak ile hiç görmemek ayrı şeydir.
     *
     * @return list<string>|null
     */
    public function oldPrices(): ?array
    {
        return str_starts_with((string) $this->validated('confirm'), self::token($this->event(), []))
            ? array_values(array_filter((array) $this->validated('old_prices'), is_string(...))) : null;
    }

    /** Önizlemesi görülen girdiler mi? Biri değişirse yeniden önizlenir. */
    public function isConfirmed(): bool
    {
        $old = $this->oldPrices();

        return $old !== null && $this->validated('confirm') === self::token($this->event(), $old);
    }

    /**
     * @param  array{split_on: string, merge_ratio: int|null, bonus_ratio: int|null, rights_ratio: int|null, rights_price: int|null, rights_until: string|null}  $event
     * @param  list<string>  $oldPrices
     */
    public static function token(array $event, array $oldPrices): string
    {
        return implode('|', [...array_values($event), '']).implode('|', $oldPrices);
    }

    public function attributes(): array
    {
        return [
            'split_on' => __('stocks.split.date'), 'bonus' => __('stocks.split.bonus'), 'cut' => __('stocks.split.cut'),
            'rights' => __('stocks.split.rightsRatio'), 'rights_price' => __('stocks.split.rightsPrice'), 'rights_until' => __('stocks.split.rightsUntil'),
        ];
    }

    public function messages(): array
    {
        return [
            'bonus.regex' => __('stocks.error.percent'), 'cut.regex' => __('stocks.error.percent'), 'rights.regex' => __('stocks.error.percent'),
            'rights_price.regex' => __('stocks.error.price'),
        ];
    }

    /** Yüzde → on milyonda bir: "33.33333" → 3333333. */
    private function ratio(string $field): int
    {
        return $this->filled($field) ? (int) DecimalText::toScaled((string) $this->input($field), 5) : 0;
    }
}
