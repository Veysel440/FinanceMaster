<?php

namespace App\Services\Categorization;

/**
 * Kullanıcının açıklamalara verdiği kategorilerin özeti (en yeniden eskiye).
 * Bir açıklama için en uygun kategoriyi şu sırayla arar:
 *
 * 1. Tam eşleşme: aynı açıklama (normalleştirilmiş).
 * 2. Önek: yazılan metinle başlayan bir açıklama (en az 3 harf; yazarken öneri).
 * 3. İlk kelime: aynı ilk kelime (en az 4 harf; "MİGROS ŞUBE 12" ~ "Migros").
 *
 * Her adımda önce aynı türdeki (gelir/gider) kayıtlara bakılır.
 */
final class CategoryHistory
{
    /** @param  list<array{text: string, type: string, category_id: int}>  $entries */
    public function __construct(private array $entries) {}

    /** @return array{category_id: int, match: 'exact'|'prefix'|'word'}|null */
    public function match(?string $description, ?string $type = null): ?array
    {
        $text = CategorySuggester::normalize($description);
        if ($text === '') {
            return null;
        }
        $word = explode(' ', $text)[0];

        $rules = [
            'exact' => fn (string $e) => $e === $text,
            'prefix' => fn (string $e) => mb_strlen($text) >= 3 && str_starts_with($e, $text),
            'word' => fn (string $e) => mb_strlen($word) >= 4 && explode(' ', $e)[0] === $word,
        ];

        foreach ($rules as $match => $test) {
            $found = null;
            foreach ($this->entries as $entry) {
                if (! $test($entry['text'])) {
                    continue;
                }
                if ($type === null || $entry['type'] === $type) {
                    return ['category_id' => $entry['category_id'], 'match' => $match];
                }
                $found ??= $entry;
            }
            if ($found !== null) {
                return ['category_id' => $found['category_id'], 'match' => $match];
            }
        }

        return null;
    }
}
