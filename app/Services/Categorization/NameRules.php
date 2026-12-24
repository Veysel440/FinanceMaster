<?php

namespace App\Services\Categorization;

/**
 * Kategori adını anahtar sözcüklerle eşler. Ad, öneri motorunun
 * normalleştirmesinden geçer (Türkçe harfler sadeleşir, "Doğalgaz" → "dogalgaz").
 * Sözcük, anahtarla başlıyorsa eşleşir; 3 harf ve altındaki anahtarlar tam sözcük
 * ister ("su" → "sut"u yakalamasın). Kurallar sırayla denenir, ilk eşleşme kazanır.
 */
final class NameRules
{
    /**
     * @template T
     *
     * @param  list<array{T, list<string>}>  $rules
     * @return T|null
     */
    public static function match(string $name, array $rules): mixed
    {
        $words = explode(' ', CategorySuggester::normalize($name));
        foreach ($rules as [$result, $keys]) {
            foreach ($keys as $key) {
                if (str_contains($key, ' ')) {
                    if (str_contains(' '.implode(' ', $words).' ', ' '.$key)) {
                        return $result;
                    }

                    continue;
                }
                foreach ($words as $word) {
                    if (strlen($key) <= 3 ? $word === $key : str_starts_with($word, $key)) {
                        return $result;
                    }
                }
            }
        }

        return null;
    }
}
