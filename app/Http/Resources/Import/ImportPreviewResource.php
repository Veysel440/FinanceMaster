<?php

namespace App\Http\Resources\Import;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ekstre önizlemesi.
 *
 * @property array{headers: list<string>, mapping: array{date_column: int|null, description_column: int|null, amount_column: int|null, debit_column: int|null, credit_column: int|null, invert: bool}, date_format: string|null, truncated: bool, currency: string, rows: list<array<string, mixed>>} $resource
 */
class ImportPreviewResource extends JsonResource
{
    public function toArray($request)
    {
        $m = $this->resource['mapping'];
        $column = fn (string $key): ?int => $m[$key] === null ? null : (int) $m[$key];

        return [
            /** @var list<string> Başlık satırındaki sütun adları. */
            'headers' => array_map('strval', $this->resource['headers']),
            /** Kullanılan sütun eşlemesi (0'dan başlayan sütun sırası). */
            'mapping' => [
                'date_column' => $column('date_column'),
                'description_column' => $column('description_column'),
                'amount_column' => $column('amount_column'),
                'debit_column' => $column('debit_column'),
                'credit_column' => $column('credit_column'),
                'invert' => (bool) $m['invert'],
            ],
            /** Algılanan tarih biçimi (PHP biçimi, ör. "d.m.Y"). */
            'date_format' => $this->resource['date_format'] === null ? null : (string) $this->resource['date_format'],
            /** Dosya satır sınırını aştı; yalnızca ilk satırlar gösterildi. */
            'truncated' => (bool) $this->resource['truncated'],
            /** Hesabın para birimi. */
            'currency' => (string) $this->resource['currency'],
            'rows' => ImportRowResource::collection($this->resource['rows']),
        ];
    }
}
