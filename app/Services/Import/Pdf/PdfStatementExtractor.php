<?php

namespace App\Services\Import\Pdf;

use App\Services\Import\InvalidStatementFile;
use App\Services\Import\StatementParser;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * PDF ekstreden hücre tablosu çıkarır (ADR 0020). PDF'te tablo yoktur;
 * yalnızca sayfadaki konumlarıyla metin parçaları vardır. Algoritma:
 *
 * 1. Parçalar: her metin parçası (sayfa, x, y, yazı boyu, metin).
 * 2. Satırlar: parçalar sayfa ve y'ye göre sıralanır; y farkı yazı boyunun
 *    küçük bir kesrinden az olanlar aynı satırdır. Satır içinde, aralarındaki
 *    boşluk bir harf genişliğinden dar olan parçalar tek hücre olur.
 * 3. Başlık: tarih ve tutar sütunu içeren ilk satır. Her başlık hücresi bir
 *    sütun çapasıdır. Sonraki sayfalarda tekrarlanan başlık atlanır.
 * 4. Kalem satırları: tarihle başlayan satır yeni kalem açar. Tutar biçimli
 *    hücre, ortası en yakın sayısal sütuna (tutar, borç, alacak, puan…) gider:
 *    sağa, sola ya da ortaya hizalı rakamlar aynı sütunu bulur. Metin hücresi
 *    başladığı aralıktaki sütuna; o sütun sayısalsa açıklamaya.
 * 5. Devam satırları: tarihsiz, tutarsız ve açıklama sütununda başlayan, bir
 *    önceki kalemin hemen altındaki satır o kalemin açıklamasına eklenir
 *    (iki satıra taşan işyeri adı).
 * 6. Özet: "dönem borcu" ve "önceki dönem borcu" satırlarındaki tutarlar
 *    mutabakat için okunur.
 *
 * Başlık bulunamazsa her tarihli satır [tarih, açıklama, tutar, tutar 2…]
 * olarak okunur; kullanıcı önizlemede doğru tutar sütununu seçebilir.
 *
 * Çıkan tablo CSV ile aynı yoldan (StatementParser::parseTable) okunur:
 * tarih biçimi, tutar çözme, şablonlar ve hatalar tek yerde kalır.
 */
class PdfStatementExtractor
{
    public const MAX_PAGES = 50;

    public const MAX_FRAGMENTS = 100_000;

    /** Kütüphanenin tek akışı açarken kullanabileceği en fazla bellek. */
    private const DECODE_LIMIT = 8 * 1024 * 1024;

    /** Gerçek PDF'lerde iç içe nesne derinliği 20'yi geçmez; derin özyineleme yığını tüketmesin. */
    private const MAX_NESTING = 64;

    /**
     * Bir hücrede en fazla bu kadar karakter birikir. Açıklama zaten 255
     * karaktere kısaltılır; sınırsız eklemede binlerce devam satırı her
     * eklemede metni baştan kopyalar (satır sayısının karesi kadar iş).
     */
    private const MAX_CELL = 1024;

    private const DATE = '/^(\d{1,2}[.\/-]\d{1,2}[.\/-]\d{2,4}|\d{4}-\d{2}-\d{2})(?=\s|$)/';

    private const MONEY = '/^[-+(]?\s*(?:\d{1,3}(?:[.,\s]\d{3})+|\d+)[.,]\d{2}\)?\s*(?:TL|TRY|₺|USD|EUR)?\s*[-+]?$/u';

    private const PREVIOUS_KEYWORDS = ['onceki donem borcu', 'onceki ekstre borcu', 'gecen donem borcu', 'devreden borc', 'onceki donemden devreden'];

    private const TOTAL_KEYWORDS = ['donem borcu', 'ekstre borcu', 'hesap kesim borcu', 'toplam borc', 'odenmesi gereken'];

    public function __construct(
        private PdfGuard $guard,
        private StatementParser $parser,
    ) {}

    /**
     * @return array{table: list<list<string>>, summary: array{total_due: int|null, previous: int|null}}
     *
     * @throws InvalidStatementFile
     */
    public function extract(string $bytes): array
    {
        $this->guard->check($bytes);

        $lines = $this->lines($this->fragments($bytes));
        if ($lines === []) {
            throw new InvalidStatementFile(InvalidStatementFile::PDF_NO_TEXT);
        }

        $header = $this->findHeader($lines);
        $table = $header === null ? $this->freeRows($lines) : $this->alignedRows($lines, $header);

        return ['table' => $table, 'summary' => $this->summary($lines)];
    }

    /**
     * @return list<array{page: int, x: float, y: float, size: float, text: string}>
     */
    private function fragments(string $bytes): array
    {
        $config = new Config;
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(self::DECODE_LIMIT);
        $config->setDataTmFontInfoHasToBeIncluded(true);
        $config->setMaxNestingDepth(self::MAX_NESTING);

        try {
            $pages = (new Parser([], $config))->parseContent($bytes)->getPages();
            if (count($pages) > self::MAX_PAGES) {
                throw new InvalidStatementFile(InvalidStatementFile::PDF_TOO_MANY_PAGES);
            }

            $fragments = [];
            foreach (array_values($pages) as $p => $page) {
                foreach ($page->getDataTm() as $item) {
                    $text = trim((string) preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', mb_strcut((string) ($item[1] ?? ''), 0, self::MAX_CELL * 2)));
                    if ($text === '') {
                        continue;
                    }
                    $tm = $item[0];
                    $scale = abs((float) $tm[0]) ?: abs((float) $tm[3]) ?: 1.0;
                    $size = max(1.0, min(72.0, (float) ($item[3] ?? 1) * $scale));
                    $fragments[] = ['page' => $p, 'x' => (float) $tm[4], 'y' => (float) $tm[5], 'size' => $size, 'text' => $text];
                    if (count($fragments) > self::MAX_FRAGMENTS) {
                        throw new InvalidStatementFile(InvalidStatementFile::PDF_TOO_COMPLEX);
                    }
                }
            }
        } catch (InvalidStatementFile $e) {
            throw $e;
        } catch (Throwable $e) {
            $reason = str_contains($e->getMessage(), 'Secured') ? InvalidStatementFile::PDF_ENCRYPTED : InvalidStatementFile::PDF_UNREADABLE;
            throw new InvalidStatementFile($reason);
        }

        return $fragments;
    }

    /**
     * Parçaları satırlara, satır içindeki bitişik parçaları hücrelere toplar.
     *
     * @param  list<array{page: int, x: float, y: float, size: float, text: string}>  $fragments
     * @return list<array{page: int, y: float, size: float, cells: list<array{x: float, w: float, text: string}>}>
     */
    private function lines(array $fragments): array
    {
        usort($fragments, fn ($a, $b) => [$a['page'], -$a['y'], $a['x']] <=> [$b['page'], -$b['y'], $b['x']]);

        $lines = [];
        $current = null;
        foreach ($fragments as $f) {
            if ($current !== null && $current['page'] === $f['page'] && abs($current['y'] - $f['y']) <= $current['size'] * 0.3) {
                $current['frags'][] = $f;

                continue;
            }
            if ($current !== null) {
                $lines[] = $this->cellsOf($current);
            }
            $current = ['page' => $f['page'], 'y' => $f['y'], 'size' => $f['size'], 'frags' => [$f]];
        }
        if ($current !== null) {
            $lines[] = $this->cellsOf($current);
        }

        return $lines;
    }

    /**
     * @param  array{page: int, y: float, size: float, frags: list<array{x: float, size: float, text: string}>}  $line
     * @return array{page: int, y: float, size: float, cells: list<array{x: float, w: float, text: string}>}
     */
    private function cellsOf(array $line): array
    {
        $frags = $line['frags'];
        usort($frags, fn ($a, $b) => $a['x'] <=> $b['x']);

        $cells = [];
        foreach ($frags as $f) {
            // Genişlik tahmini: harf başına yarım yazı boyu (Helvetica ortalaması).
            $width = mb_strlen($f['text']) * $f['size'] * 0.5;
            $last = array_key_last($cells);
            if ($last !== null && $f['x'] - ($cells[$last]['x'] + $cells[$last]['w']) < $f['size'] * 0.6) {
                $cells[$last]['text'] = self::join($cells[$last]['text'], $f['text']);
                $cells[$last]['w'] = max($cells[$last]['w'], $f['x'] + $width - $cells[$last]['x']);

                continue;
            }
            $cells[] = ['x' => $f['x'], 'w' => $width, 'text' => $f['text']];
        }

        return ['page' => $line['page'], 'y' => $line['y'], 'size' => $line['size'], 'cells' => $cells];
    }

    /**
     * @param  list<array{page: int, y: float, size: float, cells: list<array{x: float, w: float, text: string}>}>  $lines
     * @return array{index: int, cells: list<array{x: float, w: float, text: string}>, kinds: list<string|null>}|null
     */
    private function findHeader(array $lines): ?array
    {
        foreach ($lines as $i => $line) {
            $kinds = array_map(fn ($c) => $this->parser->kindOf($c['text']), $line['cells']);
            if (in_array('date', $kinds, true) && array_intersect(['amount', 'debit', 'credit'], $kinds) !== []) {
                return ['index' => $i, 'cells' => $line['cells'], 'kinds' => $kinds];
            }
        }

        return null;
    }

    /**
     * @param  list<array{page: int, y: float, size: float, cells: list<array{x: float, w: float, text: string}>}>  $lines
     * @param  array{index: int, cells: list<array{x: float, w: float, text: string}>, kinds: list<string|null>}  $header
     * @return list<list<string>>
     */
    private function alignedRows(array $lines, array $header): array
    {
        $anchors = $header['cells'];
        $kinds = $header['kinds'];
        $columns = count($anchors);
        if ($columns > StatementParser::MAX_COLUMNS) {
            throw new InvalidStatementFile(InvalidStatementFile::TOO_MANY_COLUMNS);
        }
        $headerText = $this->signature($anchors);

        $dateColumn = (int) array_search('date', $kinds, true);
        $descriptionColumn = array_search('description', $kinds, true);
        $descriptionColumn = $descriptionColumn === false ? null : (int) $descriptionColumn;
        $numeric = [];
        foreach ($kinds as $i => $kind) {
            if ($kind !== 'date' && $kind !== 'description' && $i !== $descriptionColumn) {
                $numeric[] = $i;
            }
        }

        $table = [array_map(fn ($c) => $c['text'], $anchors)];
        $limit = StatementParser::MAX_ROWS + 1;
        $previous = null; // [tablo sırası, sayfa, y, yazı boyu]

        foreach (array_slice($lines, $header['index'] + 1) as $line) {
            if (count($table) > $limit) {
                break;
            }
            $cells = $line['cells'];
            if ($this->signature($cells) === $headerText) {
                $previous = null;

                continue;
            }

            $first = $cells[0]['text'];
            if (preg_match(self::DATE, $first, $m) === 1) {
                $row = array_fill(0, $columns, '');
                $row[$dateColumn] = $m[1];
                $rest = trim(substr($first, strlen($m[0])));
                foreach ($cells as $k => $cell) {
                    $text = $k === 0 ? $rest : $cell['text'];
                    if ($text === '') {
                        continue;
                    }
                    if ($k > 0 && $numeric !== [] && preg_match(self::MONEY, $text) === 1) {
                        $column = $this->nearestByCenter($cell, $anchors, $numeric);
                    } else {
                        $column = $this->byInterval($cell['x'], $anchors);
                        if ($k === 0 || in_array($column, $numeric, true) || $column === $dateColumn) {
                            $column = $descriptionColumn ?? $column;
                        }
                    }
                    $row[$column] = self::join($row[$column], $text);
                }
                $table[] = $row;
                $previous = [array_key_last($table), $line['page'], $line['y'], $line['size']];

                continue;
            }

            // Devam satırı: önceki kalemin hemen altında, açıklama sütununda, tutarsız.
            if ($previous !== null && $descriptionColumn !== null
                && $previous[1] === $line['page'] && $previous[2] - $line['y'] <= $previous[3] * 2.2
                && $this->byInterval($cells[0]['x'], $anchors) === $descriptionColumn
                && ! $this->hasMoney($cells)) {
                foreach ($cells as $cell) {
                    $table[$previous[0]][$descriptionColumn] = self::join($table[$previous[0]][$descriptionColumn], $cell['text']);
                }
                $previous[2] = $line['y'];

                continue;
            }
            $previous = null;
        }

        return $table;
    }

    /**
     * Başlıksız PDF: tarihli her satır [tarih, açıklama, tutarlar…].
     *
     * @param  list<array{page: int, y: float, size: float, cells: list<array{x: float, w: float, text: string}>}>  $lines
     * @return list<list<string>>
     */
    private function freeRows(array $lines): array
    {
        $rows = [];
        $width = 0;
        foreach ($lines as $line) {
            if (count($rows) > StatementParser::MAX_ROWS) {
                break;
            }
            if (preg_match(self::DATE, $line['cells'][0]['text'], $m) !== 1) {
                continue;
            }
            $text = [trim(substr($line['cells'][0]['text'], strlen($m[0])))];
            $amounts = [];
            foreach (array_slice($line['cells'], 1) as $cell) {
                if (preg_match(self::MONEY, $cell['text']) === 1) {
                    $amounts[] = $cell['text'];
                } else {
                    $text[] = $cell['text'];
                }
            }
            // Fazla tutar hücresi sütun sınırını aşmasın.
            $row = [$m[1], mb_strcut(trim(implode(' ', $text)), 0, self::MAX_CELL), ...array_slice($amounts, 0, StatementParser::MAX_COLUMNS - 2)];
            $width = max($width, count($row));
            $rows[] = $row;
        }

        $headers = ['Tarih', 'Açıklama'];
        for ($i = 2; $i < max(3, $width); $i++) {
            $headers[] = $i === 2 ? 'Tutar' : 'Tutar '.($i - 1);
        }

        return [$headers, ...array_map(fn ($r) => array_pad($r, count($headers), ''), $rows)];
    }

    /**
     * @param  list<array{page: int, y: float, size: float, cells: list<array{x: float, w: float, text: string}>}>  $lines
     * @return array{total_due: int|null, previous: int|null}
     */
    private function summary(array $lines): array
    {
        $summary = ['total_due' => null, 'previous' => null];
        foreach ($lines as $line) {
            $label = '';
            $amount = null;
            foreach ($line['cells'] as $cell) {
                if (preg_match(self::MONEY, $cell['text']) === 1) {
                    $amount = $cell['text'];
                } else {
                    $label .= ' '.$cell['text'];
                }
            }
            if ($amount === null) {
                continue;
            }
            $label = StatementParser::normalizeHeader($label);
            if (str_contains($label, 'asgari')) {
                continue;
            }

            $key = match (true) {
                $this->containsAny($label, self::PREVIOUS_KEYWORDS) => 'previous',
                $this->containsAny($label, self::TOTAL_KEYWORDS) => 'total_due',
                default => null,
            };
            if ($key !== null && $summary[$key] === null) {
                $summary[$key] = $this->parser->parseAmount($amount);
            }
        }

        return $summary;
    }

    /**
     * @param  array{x: float, w: float}  $cell
     * @param  list<array{x: float, w: float}>  $anchors
     * @param  list<int>  $candidates
     */
    private function nearestByCenter(array $cell, array $anchors, array $candidates): int
    {
        $center = $cell['x'] + $cell['w'] / 2;
        $best = $candidates[0];
        $distance = INF;
        foreach ($candidates as $i) {
            $d = abs($anchors[$i]['x'] + $anchors[$i]['w'] / 2 - $center);
            if ($d < $distance) {
                [$best, $distance] = [$i, $d];
            }
        }

        return $best;
    }

    /** Başladığı x'ten önceki son çapanın sütunu (ilk sütun sola doğru uzar). @param  list<array{x: float}>  $anchors */
    private function byInterval(float $x, array $anchors): int
    {
        $column = 0;
        foreach ($anchors as $i => $anchor) {
            if ($anchor['x'] <= $x + 2.0) {
                $column = $i;
            }
        }

        return $column;
    }

    /** İki metni boşlukla birleştirir; hücre MAX_CELL bayta ulaşınca ekleme durur. */
    private static function join(string $a, string $b): string
    {
        if (strlen($a) >= self::MAX_CELL) {
            return $a;
        }
        $joined = trim($a.' '.$b);

        return strlen($joined) > self::MAX_CELL ? mb_strcut($joined, 0, self::MAX_CELL) : $joined;
    }

    /** @param  list<array{text: string}>  $cells */
    private function hasMoney(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (preg_match(self::MONEY, $cell['text']) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<array{text: string}>  $cells */
    private function signature(array $cells): string
    {
        return StatementParser::normalizeHeader(implode(' ', array_map(fn ($c) => $c['text'], $cells)));
    }

    /** @param  list<string>  $needles */
    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
