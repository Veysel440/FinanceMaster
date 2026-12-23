<?php

namespace App\Http\Resources\Import;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ekstre önizlemesi.
 *
 * @property array{source: 'csv'|'pdf'|'xlsx', headers: list<string>, mapping: array{date_column: int|null, description_column: int|null, amount_column: int|null, debit_column: int|null, credit_column: int|null, invert: bool}, date_format: string|null, truncated: bool, currency: string, as_of: int, rows: list<array<string, mixed>>, template: array{source: string, id: int|null, name: string|null}, statement: array{total_due: string|null, previous: string|null, rows_net: string, difference: string|null}|null} $resource
 */
class ImportPreviewResource extends JsonResource
{
    public function toArray($request)
    {
        $m = $this->resource['mapping'];
        $column = fn (string $key): ?int => $m[$key] === null ? null : (int) $m[$key];
        $template = $this->resource['template'];
        $statement = $this->resource['statement'];

        return [
            /** @var 'csv'|'pdf'|'xlsx' Dosyanın içeriğinden anlaşılan biçimi. */
            'source' => $this->resource['source'],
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
            /** Eşlemenin nereden geldiği: istekte verildi, öğrenilmiş şablon, hazır banka şablonu, benzer şablon ya da tahmin. */
            'template' => [
                /** @var 'manual'|'user'|'bank'|'similar'|'guess' */
                'source' => $template['source'],
                /** @var int|null Öğrenilmiş şablonun kimliği. */
                'id' => $template['id'] === null ? null : (int) $template['id'],
                /** @var string|null */
                'name' => $template['name'] === null ? null : (string) $template['name'],
            ],
            /** Algılanan tarih biçimi (PHP biçimi, ör. "d.m.Y"). */
            'date_format' => $this->resource['date_format'] === null ? null : (string) $this->resource['date_format'],
            /** Dosya satır sınırını aştı; yalnızca ilk satırlar gösterildi. */
            'truncated' => (bool) $this->resource['truncated'],
            /** Kaydederken geri gönderilir: önizlemeden sonra eklenen aynı kayıtlar 409 `import_stale` verir. */
            'as_of' => (string) $this->resource['as_of'],
            /** Hesabın para birimi. */
            'currency' => (string) $this->resource['currency'],
            /**
             * PDF ekstrenin özetiyle mutabakat; özet bulunamadıysa null. Tutarlar işaretli
             * ondalık metindir. difference ≠ 0 ise okunamayan ya da fazla okunan satır var.
             */
            'statement' => $statement === null ? null : [
                /** @var string|null Dönem borcu. */
                'total_due' => $statement['total_due'] === null ? null : (string) $statement['total_due'],
                /** @var string|null Önceki dönemden devreden borç. */
                'previous' => $statement['previous'] === null ? null : (string) $statement['previous'],
                /** Satırların net toplamı (harcamalar − ödemeler). */
                'rows_net' => (string) $statement['rows_net'],
                /** @var string|null Dönem borcu − devreden − satırlar; satırlar kesildiyse ya da dönem borcu yoksa null. */
                'difference' => $statement['difference'] === null ? null : (string) $statement['difference'],
            ],
            'rows' => ImportRowResource::collection($this->resource['rows']),
        ];
    }
}
