<?php

namespace App\Http\Requests\Report;

use App\Domain\Money\Currency;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PeriodReportRequest extends FormRequest
{
    /** Özel aralık en çok bir yıl; daha uzunu yıllık görünümle bakılır. */
    public const MAX_CUSTOM_DAYS = 366;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Bugüne kadarki hafta, ay (varsayılan) ya da yıl; `custom` için `from` ve `to` gerekir. */
            'period' => ['nullable', 'in:week,month,year,custom'],
            'from' => ['required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            /** Aralık en çok 366 gün olabilir. */
            'to' => ['required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.BusinessDate::today()->addYear()->toDateString()],
            /** Yalnızca bu para birimindeki kayıtlar; verilmezse ana para birimi. */
            'currency' => ['nullable', Rule::enum(Currency::class)],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && $this->input('period') === 'custom' && $this->day('from')->diffInDays($this->day('to')) >= self::MAX_CUSTOM_DAYS) {
                $validator->errors()->add('to', __('web.reports.customHint'));
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['from' => __('web.reports.from'), 'to' => __('web.reports.to')];
    }

    public function day(string $field): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->input($field));
    }
}
