<?php

namespace App\Http\Requests\Web;

use App\Models\Transaction;
use App\Models\Warranty;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;

/** Garantisi izlenen ürün: ekleme ve düzeltme (ADR 0086). */
class SaveWarrantyForm extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $userId = (int) $this->user()?->id;
        $creating = $this->route('warranty') === null;

        return [
            'name' => ['bail', 'required', 'string', 'max:80', function (string $attribute, mixed $value, Closure $fail) use ($creating, $userId) {
                if ($creating && Warranty::where('user_id', $userId)->count() >= Warranty::MAX_PER_USER) {
                    $fail(__('warranty.form.limit', ['max' => Warranty::MAX_PER_USER]));
                }
            }],
            'seller' => ['nullable', 'string', 'max:80'],
            'online' => ['required', 'boolean'],
            'delivered_on' => ['required', 'date_format:Y-m-d', 'after:1999-12-31', 'before_or_equal:'.BusinessDate::todayString()],
            'return_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'warranty_months' => ['required', 'integer', 'min:0', 'max:240'],
            // Yalnızca düzeltmede sorulur.
            'repair_days' => $creating ? ['prohibited'] : ['required', 'integer', 'min:0', 'max:3650'],
            // İşlem yalnızca eklerken bağlanır.
            'transaction_id' => $creating ? ['bail', 'nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($userId) {
                if (! self::purchases($userId)->whereKey($value)->exists()) {
                    $fail(__('warranty.form.notPurchase'));
                }
            }] : ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return collect(['name', 'seller', 'online', 'delivered_on', 'return_days', 'warranty_months', 'repair_days'])
            ->mapWithKeys(fn (string $field) => [$field => __('warranty.form.fields.'.$field)])->all();
    }

    /** @return Builder<Transaction> Garantisi izlenebilecek işlemler: kullanıcının giderleri, iade kayıtları hariç. */
    public static function purchases(int $userId): Builder
    {
        return Transaction::query()->where('user_id', $userId)->where('type', 'expense')->whereNull('reverses_transaction_id');
    }
}
