<?php

namespace App\Http\Requests\Circle;

use App\Domain\Market\DecimalText;
use App\Domain\Market\MarketSymbol;
use App\Models\SavingsCircle;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Gün: ekleme ve düzeltme (ADR 0093). */
class SaveSavingsCircleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->route('circle') === null;

        return [
            'name' => ['bail', 'required', 'string', 'max:80', function (string $attribute, mixed $value, Closure $fail) use ($creating) {
                if ($creating && SavingsCircle::where('user_id', $this->user()->id)->count() >= SavingsCircle::MAX_PER_USER) {
                    $fail(__('circle.error.limit', ['max' => SavingsCircle::MAX_PER_USER]));
                }
            }],
            'asset' => ['required', Rule::in(SavingsCircle::ASSETS)],
            /** Bir hissenin her dönem koyduğu miktar ("5000.00", "2.5"); çeyrek, yarım ve tam altında tam sayı. */
            'quantity' => ['bail', 'required', 'string', 'regex:/^\d{1,7}'.($this->isCoin() ? '' : '(\.\d{1,2})?').'$/D', function (string $attribute, mixed $value, Closure $fail) {
                if (DecimalText::toScaled($value, 4) < 1) {
                    $fail(__('portfolio.error.positive'));
                }
            }],
            /** Toplam hisse, yani dönem sayısı. */
            'rounds' => ['required', 'integer', 'min:2', 'max:'.SavingsCircle::MAX_ROUNDS],
            /** Kullanıcının hisse sayısı. */
            'shares' => ['required', 'integer', 'min:1', 'max:'.SavingsCircle::MAX_SHARES, 'lt:rounds'],
            /** Kullanıcının alacağı dönemler; kura çekilmediyse boş. */
            'turns' => ['nullable', 'array', 'list', 'max:'.SavingsCircle::MAX_SHARES],
            'turns.*' => ['integer', 'distinct'],
            'frequency' => ['required', Rule::in(SavingsCircle::FREQUENCIES)],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'],
        ];
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $turns = $this->turns();
            if ($turns !== [] && (min($turns) < 1 || max($turns) > $this->integer('rounds'))) {
                $validator->errors()->add('turns', __('circle.error.turnRange', ['max' => $this->integer('rounds')]));
            } elseif (count($turns) > $this->integer('shares')) {
                $validator->errors()->add('turns', __('circle.error.turnCount', ['count' => $this->integer('shares')]));
            }
        }];
    }

    /** @return array{name: string, asset: string, quantity: int, shares: int, frequency: string, starts_on: string} */
    public function circle(): array
    {
        return [
            'name' => (string) $this->validated('name'),
            'asset' => (string) $this->validated('asset'),
            'quantity' => (int) DecimalText::toScaled($this->validated('quantity'), 4),
            'shares' => (int) $this->validated('shares'),
            'frequency' => (string) $this->validated('frequency'),
            'starts_on' => (string) $this->validated('starts_on'),
        ];
    }

    /** @return list<int> */
    public function turns(): array
    {
        return array_values(array_map(intval(...), (array) $this->input('turns')));
    }

    public function attributes(): array
    {
        return ['turns.*' => __('circle.form.fields.turns'), ...collect(['name', 'asset', 'quantity', 'rounds', 'shares', 'turns', 'frequency', 'starts_on'])
            ->mapWithKeys(fn (string $field) => [$field => __('circle.form.fields.'.$field)])->all()];
    }

    public function messages(): array
    {
        return [
            'quantity.regex' => __($this->isCoin() ? 'portfolio.error.whole' : 'circle.error.number'),
            'shares.lt' => __('circle.error.shares'),
        ];
    }

    private function isCoin(): bool
    {
        $asset = $this->input('asset');

        return is_string($asset) && (MarketSymbol::tryFrom($asset)?->isCoin() ?? false);
    }
}
