<?php

namespace App\Http\Requests\Web;

use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\RentalHome;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Kiraya verilen ev: ekleme ve düzeltme (ADR 0091). */
class SaveRentalHomeForm extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $userId = (int) $this->user()?->id;
        $creating = $this->route('home') === null;

        return [
            'name' => ['bail', 'required', 'string', 'max:80', function (string $attribute, mixed $value, Closure $fail) use ($creating, $userId) {
                if ($creating && RentalHome::where('user_id', $userId)->count() >= RentalHome::MAX_PER_USER) {
                    $fail(__('rentTax.form.limit', ['max' => RentalHome::MAX_PER_USER]));
                }
            }],
            /** Kiranın okunacağı kaynak: `rule:12` ya da `category:5`; null: toplam elle yazılır. */
            'source' => ['bail', 'nullable', 'string', 'regex:/^(rule|category):[1-9]\d{0,17}$/', function (string $attribute, mixed $value, Closure $fail) use ($userId) {
                [$kind, $id] = explode(':', (string) $value);
                $found = $kind === 'rule'
                    ? RecurringRule::whereKey($id)->where('user_id', $userId)->where('type', 'income')
                    : Category::whereKey($id)->where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_default', true));
                if (! $found->exists()) {
                    $fail(__('validation.exists', ['attribute' => __('rentTax.form.source')]));

                    return;
                }
                $taken = RentalHome::where('user_id', $userId)->whereKeyNot((int) $this->route('home'))
                    ->where($kind === 'rule' ? 'recurring_rule_id' : 'category_id', $id)->exists();
                if ($taken) {
                    $fail(__('rentTax.form.sourceTaken'));
                }
            }],
            /** Kaydedilen kiranın kullanıcıya ait payı: `share_part` / `share_whole`. */
            'share_part' => ['required', 'integer', 'min:1', 'lte:share_whole'],
            'share_whole' => ['required', 'integer', 'min:1', 'max:10000'],
        ];
    }

    /** @return array<string, mixed> */
    public function home(): array
    {
        $data = $this->validated();
        [$kind, $id] = explode(':', ($data['source'] ?? null) ?: ':');

        return [
            'name' => $data['name'], 'share_part' => (int) $data['share_part'], 'share_whole' => (int) $data['share_whole'],
            'recurring_rule_id' => $kind === 'rule' ? (int) $id : null, 'category_id' => $kind === 'category' ? (int) $id : null,
        ];
    }

    public function attributes(): array
    {
        return collect(['name', 'source', 'share_part', 'share_whole'])->mapWithKeys(fn (string $f) => [$f => __('rentTax.form.'.$f)])->all();
    }
}
