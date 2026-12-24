<?php

namespace App\Http\Resources\Category;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Açıklamaya göre önerilen kategori.
 *
 * @property array{category_id: int, match: string, rule_id?: int, rename_to?: string|null, project_id?: int|null}|null $resource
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
             * Eşleşme türü: kullanıcının kuralı, aynı açıklama, yazılanla başlayan açıklama ya da aynı ilk kelime.
             *
             * @var 'rule'|'exact'|'prefix'|'word'|null
             */
            'match' => $r['match'] ?? null,
            /** Uyan kural (yalnızca `match` = rule). */
            'rule_id' => isset($r['rule_id']) ? (int) $r['rule_id'] : null,
            /** Kuralın önerdiği temiz açıklama. */
            'rename_to' => isset($r['rename_to']) ? (string) $r['rename_to'] : null,
            /** Kuralın bağladığı proje; bugün projenin günleri dışındaysa null. */
            'project_id' => isset($r['project_id']) ? (int) $r['project_id'] : null,
        ];
    }
}
