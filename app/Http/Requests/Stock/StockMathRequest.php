<?php

namespace App\Http\Requests\Stock;

use App\Domain\Market\DecimalText;
use App\Domain\Portfolio\Trade;
use App\Domain\Stocks\StockMath;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Borsa hesaplayıcılarının girdisi (ADR 0097). Sayılar noktalı ondalık metindir ("38.50"). Hiçbir şey kaydedilmez. */
class StockMathRequest extends FormRequest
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

    public function authorize(): bool
    {
        abort_unless(config('stocks.enabled'), 404);

        return $this->user() !== null;
    }

    /** @return array<string, array{string, bool}> */
    protected function fields(): array
    {
        $kind = $this->input('kind');

        return is_string($kind) ? self::FIELDS[$kind] ?? [] : [];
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

    /** @return array<string, int|null> Hesaplayıcının alanları, StockMath birimlerinde ve sırasında. */
    public function numbers(): array
    {
        $fields = array_keys($this->fields());

        return array_map($this->scaled(...), array_combine($fields, $fields));
    }

    protected function scaled(string $field): ?int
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
