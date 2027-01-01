<?php

namespace App\Http\Requests\Web;

use App\Domain\Market\DecimalText;
use App\Domain\Portfolio\Trade;
use App\Domain\Stocks\StockMath;
use App\Http\Support\DecimalInput;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Borsa hesaplayıcıları (ADR 0097). Veritabanına yazmaz; sayılar adreste görünmesin
 * diye her hesaplayıcının son denemesi oturumda durur (ADR 0042 ile aynı yol).
 */
class TryStockMathForm extends FormRequest
{
    public const LEVERAGE = 'kaldirac';

    public const RISK = 'zarar-durdur';

    public const RATIOS = 'oranlar';

    public const SPLIT = 'bedelli-bedelsiz';

    /** Hesaplayıcı → alan → [tür, zorunlu mu]. Sıra, StockMath yönteminin parametre sırasıdır. */
    public const FIELDS = [
        self::LEVERAGE => ['own' => ['money', true], 'credit' => ['money', true], 'margin' => ['percent', false]],
        self::RISK => ['entry' => ['price', true], 'stop' => ['price', true], 'goal' => ['price', false], 'quantity' => ['lots', true]],
        self::RATIOS => ['price' => ['price', true], 'earnings' => ['price', false], 'book' => ['price', false], 'dividend' => ['price', false]],
        self::SPLIT => ['lots' => ['lots', true], 'last' => ['price', true], 'bonus' => ['percent', false], 'rights' => ['percent', false], 'rights_price' => ['price', false]],
    ];

    /** Tür → [ondalık basamak, biçim]. */
    private const TYPES = [
        'money' => [2, '/^\d{1,9}(\.\d{1,2})?$/D'],
        'price' => [4, '/^\d{1,6}(\.\d{1,4})?$/D'],
        'lots' => [4, '/^\d{1,8}(\.\d{1,4})?$/D'],
        'percent' => [2, '/^\d{1,4}(\.\d{1,2})?$/D'],
    ];

    /** En büyük tutar, kuruş (MoneyRules::MAX_AMOUNT). */
    private const MAX_MINOR = 99_999_999_999;

    private const SESSION_KEY = 'stock_math.';

    public function authorize(): bool
    {
        abort_unless(config('stocks.enabled'), 404);

        return $this->user() !== null;
    }

    /** @return array<string, array{string, bool}> */
    private function fields(): array
    {
        $kind = $this->input('kind');

        return is_string($kind) ? self::FIELDS[$kind] ?? [] : [];
    }

    protected function prepareForValidation(): void
    {
        foreach (array_keys($this->fields()) as $field) {
            $this->merge([$field => DecimalInput::normalize($this->input($field), app()->getLocale())]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['kind' => ['required', Rule::in(array_keys(self::FIELDS))]];
        foreach ($this->fields() as $field => [$type, $required]) {
            $rules[$field] = ['bail', $required ? 'required' : 'nullable', 'string', 'regex:'.self::TYPES[$type][1], function (string $attribute, mixed $value, Closure $fail) {
                if ($this->scaled($attribute) < 1) {
                    $fail(__('stocks.calc.error.positive'));
                }
            }];
        }

        return $rules;
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $v = fn (string $field): int => $this->scaled($field) ?? 0;
            $fail = fn (string $field, string $key) => $validator->errors()->add($field, __('stocks.calc.error.'.$key));
            switch ($this->input('kind')) {
                case self::LEVERAGE:
                    if ($v('margin') >= StockMath::WHOLE) {
                        $fail('margin', 'margin');
                    }
                    break;
                case self::RISK:
                    if ($v('stop') >= $v('entry')) {
                        $fail('stop', 'stop');
                    }
                    if ($this->filled('goal') && $v('goal') <= $v('entry')) {
                        $fail('goal', 'goal');
                    }
                    if (Trade::worth($v('quantity'), max($v('entry'), $v('goal'))) > self::MAX_MINOR) {
                        $fail('quantity', 'total');
                    }
                    break;
                case self::RATIOS:
                    if (! $this->filled('earnings') && ! $this->filled('book') && ! $this->filled('dividend')) {
                        $fail('earnings', 'noRatio');
                    }
                    break;
                case self::SPLIT:
                    if (! $this->filled('bonus') && ! $this->filled('rights')) {
                        $fail('bonus', 'noSplit');
                    }
                    if ($this->filled('rights') !== $this->filled('rights_price')) {
                        $fail($this->filled('rights') ? 'rights_price' : 'rights', 'rightsPair');
                    } elseif ($v('rights_price') >= $v('last')) {
                        $fail('rights_price', 'rightsPrice');
                    }
                    if (Trade::worth($v('lots'), $v('last')) > self::MAX_MINOR) {
                        $fail('lots', 'total');
                    }
            }
        }];
    }

    /** Hata, sayfanın başına değil gönderilen hesaplayıcıya döner. */
    protected function getRedirectUrl(): string
    {
        $kind = $this->input('kind');

        return route('stocks.calc').(is_string($kind) && isset(self::FIELDS[$kind]) ? '#'.$kind : '');
    }

    public function remember(): string
    {
        $kind = (string) $this->validated('kind');
        $this->session()->put(self::SESSION_KEY.$kind, array_map($this->scaled(...), array_combine(array_keys(self::FIELDS[$kind]), array_keys(self::FIELDS[$kind]))));

        return $kind;
    }

    /** @return array<string, array<string, int|null>|null> Hesaplayıcı → son denemenin alanları. */
    public static function stored(Request $request): array
    {
        $stored = [];
        foreach (array_keys(self::FIELDS) as $kind) {
            $stored[$kind] = $request->session()->get(self::SESSION_KEY.$kind);
        }

        return $stored;
    }

    private function scaled(string $field): ?int
    {
        return DecimalText::toScaled($this->input($field), self::TYPES[$this->fields()[$field][0]][0]);
    }

    public function attributes(): array
    {
        return (array) __('stocks.calc.fields');
    }

    public function messages(): array
    {
        $messages = [];
        foreach ($this->fields() as $field => [$type]) {
            $messages[$field.'.regex'] = __('stocks.calc.error.'.$type);
        }

        return $messages;
    }
}
