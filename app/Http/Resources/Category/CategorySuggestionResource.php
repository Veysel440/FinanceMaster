<?php

namespace App\Http\Resources\Category;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Açıklamaya göre önerilen kategori.
 *
 * @property array{category_id: int, match: string}|null $resource
 */
class CategorySuggestionResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            /** Önerilen kategori; geçmişte benzer kayıt yoksa null. */
            'category_id' => $r === null ? null : (int) $r['category_id'],
            /**
             * Eşleşme türü: aynı açıklama, yazılanla başlayan açıklama ya da aynı ilk kelime.
             *
             * @var 'exact'|'prefix'|'word'|null
             */
            'match' => $r['match'] ?? null,
        ];
    }
}
