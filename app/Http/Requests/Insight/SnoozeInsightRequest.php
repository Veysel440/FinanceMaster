<?php

namespace App\Http\Requests\Insight;

use App\Services\Insights\FinancialInsights;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SnoozeInsightRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Kaç gün görünmesin. */
            'days' => ['required', 'integer', Rule::in(FinancialInsights::SNOOZE_DAYS)],
        ];
    }
}
