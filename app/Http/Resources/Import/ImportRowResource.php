<?php

namespace App\Http\Resources\Import;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Önizlemedeki bir ekstre satırı.
 *
 * @property array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null, duplicate: bool, duplicate_reason: 'same_day'|'transfer'|'installment'|'sms'|'recurring'|null, uncertain: bool, recurring: array{transaction_id: int, date: string, description: string|null, amount: string}|null, expected: array{rule_id: int, date: string, description: string|null, amount: string, amount_varies: bool}|null, installment: array{number: int, count: int}|null, category_id: int|null, project_id: int|null, rule_id: int|null, original_description: string|null} $resource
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
            /** Hesapta bu kayıt zaten var (varsayılan olarak atlanır). */
            'duplicate' => (bool) $this->resource['duplicate'],
            /** @var 'same_day'|'transfer'|'installment'|'sms'|'recurring'|null Aynı gün, tür ve tutarda kayıt var; hesabın aynı gün ve tutardaki transferi; taksit planından yazılan/yazılacak taksit; SMS ile girilmiş kayıt (±1 gün); ya da düzenli kuralın yazdığı kayıt (±5 gün). */
            'duplicate_reason' => $this->resource['duplicate_reason'] ?? null,
            /** Hangi satırın zaten kayıtlı olduğu kesin değil; kullanıcı ayrıca bakmalı (ADR 0046). */
            'uncertain' => (bool) $this->resource['uncertain'],
            /** @var array{transaction_id: int, date: string, description: string|null, amount: string}|null Düzenli kuralın yazdığı kayıt bankada farklı tutarla geldi (ör. zam). Kullanıcı seçer: kaydın tutarını düzelt (`recurring_updates`), ayrı işlem olarak yaz (`rows`) ya da atla. */
            'recurring' => $this->resource['recurring'],
            /** @var array{rule_id: int, date: string, description: string|null, amount: string, amount_varies: bool}|null Satır, henüz yazılmamış bir düzenli ödemeyi karşılıyor (bekleyen fatura ya da sıradaki tekrar). `rows` içinde `recurring_rule_id` ve `recurring_occurrence_on` ile gönderilirse o tekrar kapanır; gönderilmezse kural günü gelince ayrıca yazar. */
            'expected' => $this->resource['expected'],
            /** Açıklamada bulunan taksit ("3/12" → number 3, count 12). */
            'installment' => ($this->resource['installment'] ?? null) === null ? null : [
                'number' => (int) $this->resource['installment']['number'],
                'count' => (int) $this->resource['installment']['count'],
            ],
            /** Kuraldan ya da geçmiş kayıtlardan önerilen kategori. */
            'category_id' => $this->resource['category_id'] === null ? null : (int) $this->resource['category_id'],
            /** Uyan kuralın bağladığı proje; satır tarihi projenin günlerine düşmüyorsa null. */
            'project_id' => $this->resource['project_id'] === null ? null : (int) $this->resource['project_id'],
            /** Satıra uyan kural; kategori geçmişten geldiyse null. */
            'rule_id' => $this->resource['rule_id'] === null ? null : (int) $this->resource['rule_id'],
            /** Kural açıklamayı temizlediyse dosyadaki asıl metin. */
            'original_description' => $this->resource['original_description'] === null ? null : (string) $this->resource['original_description'],
        ];
    }
}
