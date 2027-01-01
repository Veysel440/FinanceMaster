<?php

namespace App\Http\Requests\Web;

use App\Models\StockDay;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Borsa günü ekleme (ADR 0098). */
class SaveStockDayForm extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(config('stocks.enabled'), 404);

        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $today = BusinessDate::today();

        return [
            'kind' => ['required', 'string', Rule::in(StockDay::KINDS)],
            'name' => ['required', 'string', 'max:60'],
            'on_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addYears(2)->toDateString()],
        ];
    }

    public function attributes(): array
    {
        return ['kind' => __('stocks.days.kind'), 'name' => __('stocks.days.name'), 'on_date' => __('stocks.days.date')];
    }
}
