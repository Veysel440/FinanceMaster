<?php

namespace App\Http\Requests\Web;

use App\Models\Rent;
use App\Services\Rents\Rents;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Var olan düzenli ödemeyi kira olarak işaretler (ADR 0085). */
class StoreRentForm extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $userId = (int) $this->user()?->id;

        return [
            'recurring_rule_id' => ['bail', 'required', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($userId) {
                if (! Rents::eligible($userId)->whereKey($value)->exists()) {
                    $fail(__('rent.form.notEligible'));
                } elseif (Rent::where('user_id', $userId)->count() >= Rent::MAX_PER_USER) {
                    $fail(__('rent.form.limit', ['max' => Rent::MAX_PER_USER]));
                }
            }],
            'started_on' => ['required', 'date_format:Y-m-d', 'after:1970-01-01', 'before_or_equal:'.BusinessDate::todayString()],
        ];
    }

    public function attributes(): array
    {
        return ['recurring_rule_id' => __('rent.form.rule'), 'started_on' => __('rent.form.startedOn')];
    }
}
