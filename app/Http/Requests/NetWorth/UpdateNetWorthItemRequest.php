<?php

namespace App\Http\Requests\NetWorth;

use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

class UpdateNetWorthItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            /** Satıldığı ya da bittiği gün; null kalemi açar. Unutulan alan kapanmış kalemi açmasın diye her istekte gönderilir. */
            'closed_on' => ['present', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.SaveNetWorthValueRequest::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => __('networth.form.name'), 'closed_on' => __('networth.item.closedOn')];
    }
}
