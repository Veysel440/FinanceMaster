<?php

namespace App\Http\Resources\Insight;

use App\Http\Resources\Planning\Money;
use App\Models\FinancialInsight;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * İçgörü ve istek dilindeki metni.
 *
 * @property array{insight: FinancialInsight, text: array{title: string, body: string, basis: string, action: string, url: string}} $resource
 */
class InsightResource extends JsonResource
{
    public function toArray($request)
    {
        $i = $this->resource['insight'];
        $text = $this->resource['text'];

        return [
            'id' => (int) $i->id,
            /** @var string Kural adı ("category_increase" gibi). */
            'type' => $i->type->value,
            /** @var 'spending'|'income'|'payments'|'planning'|'subscriptions'|'savings' */
            'group' => $i->type->group(),
            /** @var 'info'|'low'|'medium'|'high' */
            'severity' => (string) $i->severity,
            /** @var string Ay ("2026-11"), hafta ("2026-W47"), çeyrek ("2026-Q4") ya da yıl. */
            'period' => (string) $i->period,
            'title' => $text['title'],
            'description' => $text['body'],
            /** Hesabın dayanağı. */
            'basis' => $text['basis'],
            'action' => ['label' => $text['action'], 'path' => $text['url']],
            /** @var string|null İçgörünün ana tutarı; işareti yönünü gösterir. */
            'amount' => $i->amount_minor === null ? null : Money::decimal($i->amount_minor, $i->currency),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $i->currency,
            /** @var 'new'|'read'|'snoozed'|'dismissed'|'resolved' */
            'status' => $i->status(),
            /** @var string|null */
            'snoozed_until' => $i->snoozed_until?->toDateString(),
            /** @var string|null */
            'created_at' => $i->created_at?->toIso8601String(),
        ];
    }
}
