<?php

namespace App\Services\Import;

/**
 * Açıklama öbekleri: aynı yerden gelen satırlar (ör. "MIGROS 1234 KADIKOY",
 * "MIGROS 5678 ATASEHIR") tek bir kategori seçimini paylaşır.
 *
 * Anahtar: açıklama küçük harfe çevrilir, rakamlar ve noktalama atılır,
 * bankanın eklediği önekler (POS, HARCAMA…) düşer. Ekstrelerde işyeri adı
 * başta, şube ya da semt sonda yazıldığı için ilk sözcük en az 4 harfse
 * yalnızca o ("migros"), daha kısaysa ilk iki sözcük ("a kadikoy") alınır. Öbeğin önerilen kategorisi
 * satırların önerilerinden en sık olanıdır (eşitlikte küçük kimlik). En
 * kalabalık MAX_GROUPS öbek seçim kutusu alır; gerisi satırın kendi önerisini,
 * o da yoksa varsayılan kategoriyi kullanır. Böylece 2000 satırlık dosyada da
 * form birkaç yüz alanı geçmez.
 *
 * Satır seçimi "tersine çevirme" listesiyle gelir: varsayılan olarak hatasız
 * ve mükerrer olmayan satırlar alınır; listedeki satırın varsayılanı tersine
 * döner. Hatalı satır hiçbir durumda alınmaz.
 */
final class ImportGroups
{
    public const MAX_GROUPS = 150;

    /** Bankaların işyeri adından önce yazdığı, öbeği belirlemeyen sözcükler. */
    private const PREFIXES = ['pos', 'harcama', 'isyeri', 'işyeri', 'odeme', 'ödeme', 'alisveris', 'alışveriş', 'sanal', 'kart', 'internet', 'mobil', 'tr', 'ist', 'istanbul'];

    public static function key(?string $description): string
    {
        $text = mb_strtolower((string) $description);
        $text = (string) preg_replace('/[\p{N}\p{P}\p{S}]+/u', ' ', $text);
        $words = array_values(array_diff(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [], self::PREFIXES));
        $take = mb_strlen($words[0] ?? '') >= 4 ? 1 : 2;

        return substr(hash('xxh128', implode(' ', array_slice($words, 0, $take))), 0, 12);
    }

    /**
     * @param  list<array{line: int, description: string|null, error: string|null, category_id: int|null}>  $rows
     * @return list<array{key: string, label: string, count: int, category_id: int|null}> En kalabalıktan aza, en çok MAX_GROUPS.
     */
    public static function groups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            if ($row['error'] !== null) {
                continue;
            }
            $key = self::key($row['description']);
            $groups[$key] ??= ['key' => $key, 'label' => (string) $row['description'], 'count' => 0, 'votes' => []];
            $groups[$key]['count']++;
            if ($row['category_id'] !== null) {
                $groups[$key]['votes'][$row['category_id']] = ($groups[$key]['votes'][$row['category_id']] ?? 0) + 1;
            }
        }

        $out = [];
        foreach ($groups as $g) {
            $best = null;
            foreach ($g['votes'] as $id => $n) {
                if ($best === null || $n > $g['votes'][$best] || ($n === $g['votes'][$best] && $id < $best)) {
                    $best = $id;
                }
            }
            $out[] = ['key' => $g['key'], 'label' => $g['label'], 'count' => $g['count'], 'category_id' => $best];
        }
        usort($out, fn ($a, $b) => $b['count'] <=> $a['count'] ?: strcmp($a['label'], $b['label']));

        return array_slice($out, 0, self::MAX_GROUPS);
    }

    /** Satır varsayılan olarak alınır mı? */
    public static function includedByDefault(array $row): bool
    {
        return $row['error'] === null && ! $row['duplicate'];
    }

    /**
     * Kaydedilecek satırlar ve kategorisi bulunamayan satır sayısı.
     *
     * @param  list<array{line: int, date: string|null, description: string|null, type: string|null, amount: string|null, error: string|null, duplicate: bool, category_id: int|null, project_id?: int|null, expected?: array{rule_id: int, date: string}|null}>  $rows
     * @param  list<int>  $flipped
     * @param  array<string, int|null>  $groupChoice  Öbek anahtarı → gönderilen kategori.
     * @param  array<string, int|null>  $groupDefault  Öbek anahtarı → önerilen kategori (sunucuda hesaplanan).
     * @param  list<int>  $unlinked  Beklenen ödemeye bağlanmayacak satırlar.
     * @return array{rows: list<array{date: string, type: string, amount: string, description: string|null, category_id: int, recurring_rule_id: int|null, recurring_occurrence_on: string|null, project_id?: int}>, missing: int}
     */
    public static function plan(array $rows, array $flipped, array $groupChoice, array $groupDefault, ?int $defaultCategory, array $unlinked = []): array
    {
        $flip = array_flip($flipped);
        $out = [];
        $missing = 0;
        foreach ($rows as $row) {
            if ($row['error'] !== null || self::includedByDefault($row) === isset($flip[$row['line']])) {
                continue;
            }
            // Öbek seçimi yalnızca değiştirildiyse bütün öbeğe uygulanır; değişmediyse
            // satırın kendi önerisi (ör. kuraldan gelen) korunur.
            $key = self::key($row['description']);
            $chosen = $groupChoice[$key] ?? null;
            $changed = $chosen !== null && $chosen !== ($groupDefault[$key] ?? null);
            $category = ($changed ? $chosen : null) ?? $row['category_id'] ?? $chosen ?? $defaultCategory;
            if ($category === null) {
                $missing++;

                continue;
            }
            $expected = in_array($row['line'], $unlinked, true) ? null : ($row['expected'] ?? null);
            $out[] = [
                'date' => (string) $row['date'],
                'type' => (string) $row['type'],
                'amount' => (string) $row['amount'],
                'description' => $row['description'],
                'category_id' => $category,
                'recurring_rule_id' => $expected['rule_id'] ?? null,
                'recurring_occurrence_on' => $expected['date'] ?? null,
                // Yazılmazsa karşılanan düzenli ödemenin projesi geçer.
                ...(isset($row['project_id']) ? ['project_id' => (int) $row['project_id']] : []),
            ];
        }

        return ['rows' => $out, 'missing' => $missing];
    }
}
