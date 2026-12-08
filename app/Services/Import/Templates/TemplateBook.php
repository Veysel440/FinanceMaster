<?php

namespace App\Services\Import\Templates;

use App\Models\ImportTemplate;
use App\Services\Import\StatementParser;

/**
 * Ekstre şablonu bulma (ADR 0020).
 *
 * Parmak izi: başlık adları sadeleştirilir ("İşlem Tarihi" → "islem tarihi"),
 * boşlar atılır, tekrarlar teklenir, sıralanır ve SHA-256 alınır. Sütun sırası
 * değişse de aynı bankanın her dosyası aynı izi verir.
 *
 * Arama sırası:
 * 1. Kullanıcının öğrenilmiş şablonu (aynı iz),
 * 2. hazır banka şablonu (aynı iz),
 * 3. benzerlik (yalnızca kullanıcının şablonları): ters dizinden en az bir
 *    başlık adını paylaşan şablonlar aday olur; Jaccard benzerliği eşiği
 *    geçen ve eşlemesi bu dosyada çözülebilen en yüksek puanlı şablon.
 *    Hazır şablonlar gerçek dosyalarla doğrulanmadığından yalnızca birebir
 *    eşleşir: "Tarih, Açıklama, Tutar" gibi genel bir başlık bir bankanın
 *    adıyla etiketlenmemeli.
 *
 * Eşleme sütun adıyla saklanır, sıra numarası yalnızca aynı adın birden çok
 * kez geçtiği durumda yedektir: banka sütun eklese ya da yer değiştirse de
 * şablon doğru sütunu bulur.
 */
class TemplateBook
{
    /** Benzer şablon için gereken en düşük Jaccard benzerliği. */
    public const SIMILARITY = 0.6;

    public const FIELDS = ['date', 'description', 'amount', 'debit', 'credit'];

    /** @var list<array{name: string, fingerprint: string, names: array<string, true>, mapping: array<string, array{name: string, index: int}|null>, invert: bool}>|null */
    private static ?array $builtins = null;

    /**
     * Sadeleştirilmiş başlık adları, dosyadaki sırasıyla.
     *
     * @param  list<string>  $headers
     * @return list<string>
     */
    public static function names(array $headers): array
    {
        return array_map(fn (string $h) => StatementParser::normalizeHeader($h), $headers);
    }

    /**
     * En az iki dolu başlık adı yoksa iz yoktur (başlıksız dosya şablonlanmaz).
     *
     * @param  list<string>  $headers
     */
    public static function fingerprint(array $headers): ?string
    {
        $set = self::nameSet(self::names($headers));
        if (count($set) < 2) {
            return null;
        }
        $names = array_keys($set);
        sort($names, SORT_STRING);

        return hash('sha256', implode("\x1F", $names));
    }

    /**
     * Sütun sıralarından saklanacak eşleme: alan → {ad, sıra}.
     *
     * @param  list<string>  $headers
     * @param  array<string, int|null>  $columns  date_column, amount_column, …
     * @return array<string, array{name: string, index: int}|null>|null Tarih ya da tutar sütunu yoksa null.
     */
    public static function encode(array $headers, array $columns): ?array
    {
        $names = self::names($headers);
        $mapping = [];
        foreach (self::FIELDS as $field) {
            $index = $columns[$field.'_column'] ?? null;
            $mapping[$field] = $index !== null && isset($names[$index]) ? ['name' => $names[$index], 'index' => (int) $index] : null;
        }

        $hasAmount = $mapping['amount'] !== null || $mapping['debit'] !== null || $mapping['credit'] !== null;

        return $mapping['date'] !== null && $hasAmount ? $mapping : null;
    }

    /**
     * @param  list<string>  $headers
     * @param  bool|null  $onCard  Dosyanın açıldığı hesap kart mı; şablon başka türde öğrenildiyse yönü uygulanmaz.
     * @param  bool  $defaultInvert  Tür uyuşmadığında kullanılan yön.
     * @return array{source: 'user'|'bank'|'similar', id: int|null, name: string, mapping: array{date_column: int|null, description_column: int|null, amount_column: int|null, debit_column: int|null, credit_column: int|null, invert: bool}}|null
     */
    public function find(int $userId, array $headers, ?bool $onCard = null, bool $defaultInvert = false): ?array
    {
        $names = self::names($headers);
        $fingerprint = self::fingerprint($headers);
        if ($fingerprint === null) {
            return null;
        }

        $candidates = [];
        foreach (ImportTemplate::where('user_id', $userId)->get(['id', 'name', 'fingerprint', 'headers', 'mapping', 'invert', 'learned_on_card']) as $t) {
            $candidates[] = [
                'id' => (int) $t->id,
                'name' => (string) $t->name,
                'fingerprint' => (string) $t->fingerprint,
                'names' => self::nameSet(self::names($t->headers)),
                'mapping' => $t->mapping,
                // Kartta öğrenilen yön (harcama artı yazılır) banka hesabına,
                // bankada öğrenilen karta taşınmaz: tür farklıysa varsayılan.
                'invert' => $onCard !== null && $t->learned_on_card !== null && $t->learned_on_card !== $onCard
                    ? $defaultInvert : (bool) $t->invert,
                'user' => true,
            ];
        }
        foreach (self::builtins() as $b) {
            $candidates[] = [...$b, 'id' => null, 'user' => false];
        }

        // 1–2: aynı iz (kullanıcınınki önce gelir; liste o sırayla kuruldu).
        foreach ($candidates as $c) {
            if ($c['fingerprint'] === $fingerprint && ($resolved = $this->resolve($c['mapping'], $names)) !== null) {
                return $this->result($c['user'] ? 'user' : 'bank', $c, $resolved);
            }
        }

        // 3: ters dizin → yalnızca ortak adı olan adaylar puanlanır.
        $set = self::nameSet($names);
        $index = [];
        foreach ($candidates as $i => $c) {
            if (! $c['user']) {
                continue;
            }
            foreach ($c['names'] as $name => $_) {
                $index[$name][] = $i;
            }
        }
        $shared = [];
        foreach ($set as $name => $_) {
            foreach ($index[$name] ?? [] as $i) {
                $shared[$i] = ($shared[$i] ?? 0) + 1;
            }
        }

        $best = null;
        $bestScore = 0.0;
        foreach ($shared as $i => $common) {
            $c = $candidates[$i];
            $score = $common / (count($set) + count($c['names']) - $common);
            if ($score >= self::SIMILARITY && $score > $bestScore && ($resolved = $this->resolve($c['mapping'], $names)) !== null) {
                [$best, $bestScore] = [[$c, $resolved], $score];
            }
        }

        return $best === null ? null : $this->result('similar', $best[0], $best[1]);
    }

    /**
     * Saklanan eşlemeyi bu dosyanın sütun sıralarına çevirir. Tarih ya da
     * tutar alanı bulunamazsa şablon bu dosyaya uymaz.
     *
     * @param  array<string, mixed>  $mapping
     * @param  list<string>  $names
     * @return array<string, int|null>|null
     */
    private function resolve(array $mapping, array $names): ?array
    {
        $positions = [];
        foreach ($names as $i => $name) {
            $positions[$name][] = $i;
        }

        $columns = [];
        foreach (self::FIELDS as $field) {
            $entry = $mapping[$field] ?? null;
            if (! is_array($entry) || ! is_string($entry['name'] ?? null)) {
                $columns[$field] = null;

                continue;
            }
            $index = is_int($entry['index'] ?? null) ? $entry['index'] : -1;
            $at = $positions[$entry['name']] ?? [];
            $columns[$field] = in_array($index, $at, true) ? $index : ($at[0] ?? null);
        }

        $hasAmount = $columns['amount'] !== null || $columns['debit'] !== null || $columns['credit'] !== null;

        return $columns['date'] !== null && $hasAmount ? $columns : null;
    }

    /**
     * @param  array{id: int|null, name: string, invert: bool}  $template
     * @param  array<string, int|null>  $columns
     * @return array{source: 'user'|'bank'|'similar', id: int|null, name: string, mapping: array{date_column: int|null, description_column: int|null, amount_column: int|null, debit_column: int|null, credit_column: int|null, invert: bool}}
     */
    private function result(string $source, array $template, array $columns): array
    {
        return [
            'source' => $source,
            'id' => $template['id'],
            'name' => $template['name'],
            'mapping' => [
                'date_column' => $columns['date'],
                'description_column' => $columns['description'],
                'amount_column' => $columns['amount'],
                'debit_column' => $columns['debit'],
                'credit_column' => $columns['credit'],
                'invert' => $template['invert'],
            ],
        ];
    }

    /**
     * @param  list<string>  $names
     * @return array<string, true>
     */
    private static function nameSet(array $names): array
    {
        $set = [];
        foreach ($names as $name) {
            if ($name !== '') {
                $set[$name] = true;
            }
        }

        return $set;
    }

    /**
     * Hazır şablonlar süreç başına bir kez derlenir.
     *
     * @return list<array{name: string, fingerprint: string, names: array<string, true>, mapping: array<string, array{name: string, index: int}|null>, invert: bool}>
     */
    private static function builtins(): array
    {
        if (self::$builtins !== null) {
            return self::$builtins;
        }

        $compiled = [];
        foreach ((array) config('statement_templates', []) as $t) {
            $headers = array_values($t['headers']);
            $columns = [];
            foreach (self::FIELDS as $field) {
                $header = $t['mapping'][$field] ?? null;
                $index = $header === null ? false : array_search($header, $headers, true);
                $columns[$field.'_column'] = $index === false ? null : (int) $index;
            }
            $mapping = self::encode($headers, $columns);
            $fingerprint = self::fingerprint($headers);
            if ($mapping !== null && $fingerprint !== null) {
                $compiled[] = [
                    'name' => (string) $t['name'],
                    'fingerprint' => $fingerprint,
                    'names' => self::nameSet(self::names($headers)),
                    'mapping' => $mapping,
                    'invert' => (bool) ($t['invert'] ?? false),
                ];
            }
        }

        return self::$builtins = $compiled;
    }

    /** Testler yapılandırmayı değiştirdiğinde derlenmiş listeyi atar. */
    public static function flush(): void
    {
        self::$builtins = null;
    }
}
