<?php

namespace App\Http\Resources\Import;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Önizlemedeki bir ekstre satırı.
 *
 * @property array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null, duplicate: bool, category_id: int|null, rule_id: int|null, original_description: string|null} $resource
 */
class ImportRowResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            /** Veri satırının sırası (1'den başlar; başlık ve banka bilgisi hariç). */
            'line' => (int) $this->resource['line'],
            /** Y-m-d; çözülemediyse null. */
            'date' => $this->resource['date'] === null ? null : (string) $this->resource['date'],
            'description' => $this->resource['description'] === null ? null : (string) $this->resource['description'],
            /** @var 'income'|'expense'|null */
            'type' => $this->resource['type'],
            /** İşaretsiz ondalık metin ("245.90"). */
            'amount' => $this->resource['amount'] === null ? null : (string) $this->resource['amount'],
            /** @var 'columns_missing'|'date_invalid'|'amount_invalid'|'amount_zero'|null */
            'error' => $this->resource['error'],
            /** Hesapta aynı gün, tür ve tutarda kayıt zaten var. */
            'duplicate' => (bool) $this->resource['duplicate'],
            /** Kuraldan ya da geçmiş kayıtlardan önerilen kategori. */
            'category_id' => $this->resource['category_id'] === null ? null : (int) $this->resource['category_id'],
            /** Satıra uyan kural; kategori geçmişten geldiyse null. */
            'rule_id' => $this->resource['rule_id'] === null ? null : (int) $this->resource['rule_id'],
            /** Kural açıklamayı temizlediyse dosyadaki asıl metin. */
            'original_description' => $this->resource['original_description'] === null ? null : (string) $this->resource['original_description'],
        ];
    }
}
