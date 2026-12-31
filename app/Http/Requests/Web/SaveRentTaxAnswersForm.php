<?php

namespace App\Http\Requests\Web;

use App\Models\RentTaxAnswer;
use App\Services\Rents\RentTaxReport;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** İstisna soruları (ADR 0091). */
class SaveRentTaxAnswersForm extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', Rule::in(RentTaxReport::years(BusinessDate::today()))],
            ...array_fill_keys(RentTaxAnswer::QUESTIONS, ['required', 'boolean']),
        ];
    }

    public function attributes(): array
    {
        return array_combine(RentTaxAnswer::QUESTIONS, array_fill(0, count(RentTaxAnswer::QUESTIONS), __('rentTax.answers.field')));
    }
}
