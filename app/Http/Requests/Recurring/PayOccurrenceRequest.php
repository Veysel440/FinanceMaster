<?php

namespace App\Http\Requests\Recurring;

use App\Http\Requests\Concerns\MoneyRules;
use Illuminate\Foundation\Http\FormRequest;

/** Bekleyen faturanın ya da sıradaki tekrarın gerçek tutarı (ADR 0054). */
class PayOccurrenceRequest extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Ödenen tutar, hesabın para biriminde. */
            'amount' => $this->positiveAmount(),
            /** Ödeme günü; verilmezse tekrarın günü. */
            'date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
