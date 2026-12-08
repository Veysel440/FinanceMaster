<?php

namespace App\Http\Resources\Import;

use App\Models\ImportTemplate;
use App\Services\Import\Templates\TemplateBook;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ImportTemplate */
class ImportTemplateResource extends JsonResource
{
    public function toArray($request)
    {
        $mapping = [];
        foreach (TemplateBook::FIELDS as $field) {
            $entry = $this->mapping[$field] ?? null;
            $mapping[$field.'_column'] = is_array($entry) && isset($entry['index']) ? (int) $entry['index'] : null;
        }

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            /** @var list<string> Öğrenildiği dosyanın başlık satırı. */
            'headers' => array_map('strval', (array) $this->headers),
            /** @var array{date_column: int|null, description_column: int|null, amount_column: int|null, debit_column: int|null, credit_column: int|null} */
            'mapping' => $mapping,
            'invert' => (bool) $this->invert,
            /** Bu şablonla yapılan içe aktarma sayısı. */
            'uses' => (int) $this->uses,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
        ];
    }
}
