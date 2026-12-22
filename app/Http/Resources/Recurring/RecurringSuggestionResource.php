<?php

namespace App\Http\Resources\Recurring;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Elle girilmiş kayıtlardan bulunan düzenli ödeme ya da gelir.
 *
 * @property array{key: string, description: string, account_id: int, account: string, category_id: int, category: string, type: string, amount_minor: int, currency: string, amount_varies: bool, frequency: string, occurrences: int, last_date: string, next_date: string} $resource
 */
class RecurringSuggestionResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            /** Serinin kalıcı kimliği (öneriyi gizlemek için). */
            'key' => (string) $r['key'],
            'description' => (string) $r['description'],
            'account_id' => (int) $r['account_id'],
            'account' => (string) $r['account'],
            'category_id' => (int) $r['category_id'],
            'category' => (string) $r['category'],
            /** @var 'income'|'expense' */
            'type' => $r['type'],
            /** Son üç kaydın ortanca tutarı; yıllık ödemede son tutar. */
            'amount' => Money::ofMinor($r['amount_minor'], Currency::from($r['currency']))->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $r['currency'],
            /** Tutar kayıttan kayda %10'dan fazla değişiyor (ör. fatura). */
            'amount_varies' => (bool) $r['amount_varies'],
            /** @var 'weekly'|'monthly'|'yearly' */
            'frequency' => $r['frequency'],
            /** Bulunan kayıt sayısı. */
            'occurrences' => (int) $r['occurrences'],
            'last_date' => (string) $r['last_date'],
            /** Bir sonraki beklenen tarih (bugün ya da sonrası); kuralın başlangıcı olarak önerilir. */
            'next_date' => (string) $r['next_date'],
        ];
    }
}
