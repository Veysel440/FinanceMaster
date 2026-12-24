<?php

namespace App\Http\Requests\Rule;

use App\Domain\Money\Currency;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\TransactionRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransactionRuleRequest extends FormRequest
{
    use MoneyRules;

    /** Satır sonu ve görünmez kontrol karakterleri: kayıtlara ve günlüğe taşınmasın. */
    public const NO_CONTROL = 'not_regex:/[\x00-\x1F\x7F]/u';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** Güncellemede alanlar isteğe bağlıdır. */
    protected function presence(): string
    {
        return 'required';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->presence();

        return [
            'name' => [$required, 'string', 'max:100', self::NO_CONTROL],
            /** Küçük sayı önce denenir (1–1000, varsayılan 100). */
            'priority' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            /** Açıklama nasıl eşleşsin: içerir, ile başlar, aynısı. Kelimeler bütün olarak eşleşir. */
            'match_type' => [$required, Rule::in(TransactionRule::MATCH_TYPES)],
            /** Aranan metin; büyük/küçük harf, i/ı, rakam ve noktalama yok sayılır. */
            'pattern' => [$required, 'string', 'max:100', self::NO_CONTROL],
            /** Yalnızca gelir ya da yalnızca gider; boşsa ikisi de. */
            'type' => ['sometimes', 'nullable', 'in:income,expense'],
            /** Yalnızca bu hesaptaki kayıtlar; boşsa hepsi. */
            'account_id' => ['sometimes', 'nullable', 'integer', $this->ownActiveAccount()],
            'amount_min' => ['sometimes', 'nullable', ...$this->nonNegativeAmount()],
            'amount_max' => ['sometimes', 'nullable', ...$this->nonNegativeAmount()],
            /** Tutar koşulunun birimi; hesap seçiliyse hesabınki kullanılır. */
            'currency' => ['sometimes', 'nullable', Rule::in(Currency::codes())],
            'category_id' => [
                $required, 'integer',
                Rule::exists('categories', 'id')->where(function ($query) {
                    $query->where('user_id', $this->user()->id)->orWhere('is_default', true);
                }),
            ],
            /** Uyan kaydın bağlanacağı proje: yalnızca projesi boş ve tarihi projenin günlerine düşen kayıt bağlanır. */
            'project_id' => ['sometimes', 'nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $this->user()->id)],
            /** Uyan kayda yazılacak temiz açıklama ("MIGROS SUBE 1234" → "Migros"); boşsa açıklama değişmez. */
            'rename_to' => ['sometimes', 'nullable', 'string', 'max:200', self::NO_CONTROL],
        ];
    }
}
