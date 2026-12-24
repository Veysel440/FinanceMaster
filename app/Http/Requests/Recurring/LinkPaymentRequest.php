<?php

namespace App\Http\Requests\Recurring;

use Illuminate\Foundation\Http\FormRequest;

class LinkPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Bekleyen faturanın günü. */
            'due_on' => ['required', 'date_format:Y-m-d'],
            /** Elle yazılmış gider; kuralla aynı hesapta ve en çok beş gün uzakta. */
            'transaction_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
