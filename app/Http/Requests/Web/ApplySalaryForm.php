<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\MoneyRules;
use Illuminate\Foundation\Http\FormRequest;

/** Ekranda görülen ödeme günü ve net tutar onaylanır (ADR 0101). */
class ApplySalaryForm extends FormRequest
{
    use MoneyRules;

    protected $errorBag = 'link';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['on' => ['required', 'date_format:Y-m-d'], 'amount' => $this->positiveAmount()];
    }
}
