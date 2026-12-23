<?php

namespace App\Http\Requests\Scenario;

use Illuminate\Foundation\Http\FormRequest;

class ScenarioRangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Karşılaştırma kaç ay ileriye bakar (1-24); verilmezse 12. */
            'months' => ['sometimes', 'integer', 'min:1', 'max:'.SaveScenarioChangeRequest::MAX_MONTHS_AHEAD],
        ];
    }
}
