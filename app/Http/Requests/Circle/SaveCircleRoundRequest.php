<?php

namespace App\Http\Requests\Circle;

use Illuminate\Foundation\Http\FormRequest;

/** Dönemin toplanma günü ve sırası gelen kişi. */
class SaveCircleRoundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'],
            /** Gönderilmezse korunur, null siler. */
            'person' => ['nullable', 'string', 'max:60'],
        ];
    }

    public function attributes(): array
    {
        return ['due_on' => __('circle.round.due_on'), 'person' => __('circle.round.person')];
    }
}
