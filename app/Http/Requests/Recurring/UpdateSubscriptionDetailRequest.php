<?php

namespace App\Http\Requests\Recurring;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\SubscriptionDetail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Aboneliğe verilen işaretler (ADR 0063). Gönderilmeyen alan değişmez; null siler. */
class UpdateSubscriptionDetailRequest extends FormRequest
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
            /** Ne kadar kullanılıyor. */
            'usage' => ['sometimes', 'nullable', Rule::in(SubscriptionDetail::USAGES)],
            'importance' => ['sometimes', 'nullable', Rule::in(SubscriptionDetail::IMPORTANCES)],
            /** Ücretsiz denemenin son günü. */
            'trial_ends_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            /** Elle yazılan başka fiyat (yıllık paket gibi), kuralın biriminde. */
            'alternative_amount' => ['sometimes', 'nullable', ...array_slice($this->positiveAmount(), 1)],
            'alternative_period' => ['required_with:alternative_amount', Rule::in(SubscriptionDetail::PERIODS)],
        ];
    }

    public function attributes(): array
    {
        return [
            'usage' => __('subscriptions.detail.usage'),
            'importance' => __('subscriptions.detail.importance'),
            'trial_ends_on' => __('subscriptions.detail.trial'),
            'alternative_amount' => __('subscriptions.detail.alternative'),
            'alternative_period' => __('subscriptions.detail.period'),
        ];
    }

    /** @return array<string, mixed> Yazılacak sütunlar. */
    public function columns(): array
    {
        $data = $this->validated();
        $columns = array_intersect_key($data, array_flip(['usage', 'importance', 'trial_ends_on']));
        if (array_key_exists('alternative_amount', $data)) {
            $columns['alternative_minor'] = $data['alternative_amount'] === null ? null : Money::parseMinor((string) $data['alternative_amount']);
            $columns['alternative_period'] = $data['alternative_amount'] === null ? null : $data['alternative_period'];
        }

        return $columns;
    }
}
