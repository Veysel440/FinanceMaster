<?php

namespace App\Http\Requests\Insight;

use App\Domain\Insight\InsightType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInsightPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Gösterilmeyecek içgörü grupları; boş liste hepsini açar. */
            'muted' => ['present', 'array', 'max:'.count(InsightType::GROUPS)],
            'muted.*' => ['string', 'distinct', Rule::in(InsightType::GROUPS)],
        ];
    }
}
