<?php

namespace App\Http\Resources\Rule;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\TransactionRule;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TransactionRule */
class TransactionRuleResource extends JsonResource
{
    public function toArray($request)
    {
        $decimal = fn (?int $minor) => $minor === null || $this->currency === null
            ? null
            : Money::ofMinor($minor, Currency::from($this->currency))->toDecimal();

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'priority' => (int) $this->priority,
            'is_active' => (bool) $this->is_active,
            /** @var 'contains'|'starts_with'|'equals' */
            'match_type' => $this->match_type,
            'pattern' => (string) $this->pattern,
            /** @var 'income'|'expense'|null */
            'type' => $this->type,
            'account_id' => $this->account_id === null ? null : (int) $this->account_id,
            /** @var string|null Hesap adı (hesaba bağlıysa). */
            'account' => $this->whenLoaded('account', fn () => $this->account?->name),
            /** Ondalık metin ("150.00") ya da null. */
            'amount_min' => $decimal($this->amount_min_minor),
            'amount_max' => $decimal($this->amount_max_minor),
            /** @var string|null Tutar koşulunun birimi; tutar koşulu yoksa null. */
            'currency' => $this->currency === null ? null : (string) $this->currency,
            'category_id' => (int) $this->category_id,
            /** @var string|null */
            'category' => $this->whenLoaded('category', fn () => $this->category?->name),
            /** Uyan ve projesi boş kaydın bağlanacağı proje. */
            'project_id' => $this->project_id === null ? null : (int) $this->project_id,
            /** @var string|null Uyan kayda yazılacak temiz açıklama. */
            'rename_to' => $this->rename_to === null ? null : (string) $this->rename_to,
            'last_applied_at' => $this->last_applied_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
