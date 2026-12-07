<?php

namespace App\Services\Import;

use DateTimeImmutable;

/**
 * Banka ekstresi CSV'sini satırlara ayırır. Türk bankalarının dışa
 * aktarımlarındaki farkları kendisi çözer:
 *
 * - Kodlama: UTF-8 değilse Windows-1254 (Türkçe) varsayılır; BOM atılır.
 * - Ayraç: noktalı virgül, virgül ya da sekme; başlık satırından seçilir.
 * - Başlık: ilk satırlar banka/hesap bilgisi olabilir; tarih ve tutar
 *   sütunlarını içeren ilk satır başlık sayılır.
 * - Tutar: "1.234,56", "1,234.56", "-45,90 TL", "(45.90)" biçimleri.
 * - Tarih: sütunun tüm değerlerini çözen ilk biçim (gg.aa.yyyy önce).
 * - Tutar tek sütunda (eksi = gider) ya da borç/alacak sütunlarında olabilir.
 *
 * Sütun eşlemesi verilmezse başlık adlarından tahmin edilir; kullanıcı
 * önizlemede düzeltebilir.
 *
 * Kaynak sınırları: dosya boyutu istekte (2 MB) sınırlanır; burada ikili
 * dosyalar, çok uzun kayıtlar ve çok sütunlu satırlar reddedilir, ilk
 * MAX_ROWS veri satırından sonrası okunmaz. Böylece bozuk ya da kötü
 * niyetli bir dosya bellek ve işlemci süresini tüketemez.
 */
class StatementParser
{
    public const MAX_ROWS = 2000;

    /** Tek kaydın (tırnak içi satır sonları dâhil) en fazla bayt uzunluğu. */
    public const MAX_LINE_BYTES = 4096;

    public const MAX_COLUMNS = 50;

    /** Başlık hücreleri yanıtta döner; uzunlukları sınırlanır. */
    public const MAX_HEADER_LENGTH = 100;

    /** Başlık, ilk bu kadar satırın içinde aranır. */
    private const HEADER_SCAN = 15;

    /** @var array<string, string|null> "biçim|değer" → Y-m-d; her parseTable çağrısında sıfırlanır. */
    private array $dates = [];

    /** Başlık adı eşleşmeleri (küçük harf, Türkçe karakterler sadeleştirilmiş). */
    private const KEYWORDS = [
        'date' => ['tarih', 'date', 'islem tarihi', 'valor', 'booking date', 'transaction date'],
        'description' => ['aciklama', 'description', 'islem', 'detay', 'details', 'merchant', 'isyeri', 'karsi taraf', 'payee', 'memo'],
        'amount' => ['tutar', 'amount', 'miktar', 'islem tutari', 'value'],
        'debit' => ['borc', 'debit', 'cikis', 'withdrawal', 'harcama'],
        'credit' => ['alacak', 'credit', 'giris', 'deposit', 'yatan'],
    ];

    private const DATE_FORMATS = ['d.m.Y', 'd/m/Y', 'Y-m-d', 'd-m-Y', 'd.m.y', 'd/m/y', 'Y/m/d', 'Y.m.d', 'm/d/Y'];

    /**
     * @param  array{date_column?: int|null, description_column?: int|null, amount_column?: int|null, debit_column?: int|null, credit_column?: int|null, invert?: bool}  $mapping
     * @return array{headers: list<string>, mapping: array{date_column: int|null, description_column: int|null, amount_column: int|null, debit_column: int|null, credit_column: int|null, invert: bool}, date_format: string|null, rows: list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null}>, truncated: bool}
     *
     * @throws InvalidStatementFile
     */
    public function parse(string $contents, array $mapping = []): array
    {
        return $this->parseTable($this->csvTable($contents), $mapping);
    }

    /**
     * CSV metnini hücre tablosuna çevirir (kodlama, ayraç, tırnaklı satırlar).
     *
     * @return list<list<string>>
     *
     * @throws InvalidStatementFile
     */
    public function csvTable(string $contents): array
    {
        if (str_contains($contents, "\0")) {
            throw new InvalidStatementFile(InvalidStatementFile::BINARY);
        }

        $lines = $this->lines($this->toUtf8($contents));
        $delimiter = $this->delimiter($lines);

        return array_map(fn (string $line) => $this->cells($line, $delimiter), $lines);
    }

    /**
     * Başlık satırının sırası ve (yanıtta dönecek uzunlukta) sütun adları.
     *
     * @param  list<list<string>>  $table
     * @return array{0: int, 1: list<string>}
     */
    public function locateHeader(array $table): array
    {
        [$index, $headers] = $this->header($table);

        return [$index, array_map(fn (string $h) => mb_substr($h, 0, self::MAX_HEADER_LENGTH), $headers)];
    }

    /**
     * Hücre tablosundan (CSV ya da PDF) satırları okur.
     *
     * @param  list<list<string>>  $table
     * @param  array<string, mixed>  $mapping
     * @param  array{0: int, 1: list<string>}|null  $header  locateHeader() sonucu; verilmezse burada bulunur.
     * @return array{headers: list<string>, mapping: array{date_column: int|null, description_column: int|null, amount_column: int|null, debit_column: int|null, credit_column: int|null, invert: bool}, date_format: string|null, rows: list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null}>, truncated: bool}
     */
    public function parseTable(array $table, array $mapping = [], ?array $header = null): array
    {
        [$headerIndex, $headers] = $header ?? $this->locateHeader($table);
        $resolved = $this->resolveMapping($headers, $mapping);
        $this->dates = [];

        $dataRows = array_slice($table, $headerIndex + 1);
        $truncated = count($dataRows) > self::MAX_ROWS;
        $dataRows = array_slice($dataRows, 0, self::MAX_ROWS);

        $dateFormat = $resolved['date_column'] === null ? null
            : $this->dateFormat(array_map(fn ($r) => $r[$resolved['date_column']] ?? '', $dataRows));

        $rows = [];
        foreach ($dataRows as $cells) {
            if (implode('', $cells) === '') {
                continue;
            }
            // Satır numarası veri satırlarının sırasıdır (başlık ve banka bilgisi hariç).
            $rows[] = $this->row(count($rows) + 1, $cells, $resolved, $dateFormat);
        }

        return [
            'headers' => $headers,
            'mapping' => $resolved,
            'date_format' => $dateFormat,
            'rows' => $rows,
            'truncated' => $truncated,
        ];
    }

    private function toUtf8(string $contents): string
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;

        return mb_check_encoding($contents, 'UTF-8') ? $contents : mb_convert_encoding($contents, 'UTF-8', 'Windows-1254');
    }

    /**
     * Boş olmayan kayıtlar (tırnak içindeki satır sonları korunur). Başlık
     * arama penceresi ile MAX_ROWS veri satırından fazlası okunmaz; bir fazlası
     * alınır ki kesilme fark edilsin.
     *
     * @return list<string>
     */
    private function lines(string $contents): array
    {
        $contents = str_replace(["\r\n", "\r"], "\n", $contents);
        $limit = self::HEADER_SCAN + self::MAX_ROWS + 1;
        $lines = [];
        $buffer = '';
        $quotes = 0;

        foreach (explode("\n", $contents) as $line) {
            $buffer = $buffer === '' ? $line : $buffer."\n".$line;
            // Tırnaklar yalnızca yeni parçada sayılır: kapanmamış tırnakta tamponu
            // her satırda baştan saymak dosya boyunun karesi kadar sürerdi.
            $quotes += substr_count($line, '"');
            if (strlen($buffer) > self::MAX_LINE_BYTES) {
                throw new InvalidStatementFile(InvalidStatementFile::LINE_TOO_LONG);
            }
            // Kapanmamış tırnak: kayıt bir sonraki satırda sürüyor.
            if ($quotes % 2 === 1) {
                continue;
            }
            if (trim($buffer) !== '') {
                $lines[] = $buffer;
                if (count($lines) >= $limit) {
                    break;
                }
            }
            $buffer = '';
            $quotes = 0;
        }

        return $lines;
    }

    /** @return list<string> */
    private function cells(string $line, string $delimiter): array
    {
        // Ayraç sayısı üst sınırdır (tırnak içindekiler de sayılır); dizi kurulmadan önce bakılır.
        if (substr_count($line, $delimiter) >= self::MAX_COLUMNS) {
            $cells = str_getcsv($line, $delimiter, '"', '');
            if (count($cells) > self::MAX_COLUMNS) {
                throw new InvalidStatementFile(InvalidStatementFile::TOO_MANY_COLUMNS);
            }
        }

        return array_map(fn (?string $cell) => trim((string) $cell), str_getcsv($line, $delimiter, '"', ''));
    }

    /** @param  list<string>  $lines */
    private function delimiter(array $lines): string
    {
        $sample = implode("\n", array_slice($lines, 0, 20));
        $counts = [';' => substr_count($sample, ';'), "\t" => substr_count($sample, "\t"), ',' => substr_count($sample, ',')];
        arsort($counts);

        // Virgül hem ayraç hem ondalık olabilir; noktalı virgül ya da sekme varsa onlar öncelikli.
        if ($counts[';'] > 0 && $counts[';'] >= count($lines)) {
            return ';';
        }
        if ($counts["\t"] > 0 && $counts["\t"] >= count($lines)) {
            return "\t";
        }

        return (string) array_key_first($counts);
    }

    /**
     * @param  array<int, list<string>>  $table
     * @return array{0: int, 1: list<string>}
     */
    private function header(array $table): array
    {
        foreach (array_slice($table, 0, self::HEADER_SCAN, true) as $index => $cells) {
            $kinds = array_map(fn ($c) => $this->kindOf($c), $cells);
            $hasDate = in_array('date', $kinds, true);
            $hasAmount = array_intersect(['amount', 'debit', 'credit'], $kinds) !== [];
            if ($hasDate && $hasAmount) {
                return [$index, $cells];
            }
        }

        return [0, $table[0] ?? []];
    }

    /** Başlık adını karşılaştırma biçimine getirir: "İşlem Tarihi" → "islem tarihi". */
    public static function normalizeHeader(string $text): string
    {
        $text = strtr($text, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g', 'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c']);

        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower($text)));
    }

    /** Başlık adının türü: date, description, amount, debit, credit ya da null. */
    public function kindOf(string $header): ?string
    {
        $h = self::normalizeHeader($header);
        if ($h === '') {
            return null;
        }
        // Tam eşleşme önce: "İşlem Tarihi" tarih, "İşlem" açıklamadır.
        foreach (self::KEYWORDS as $kind => $words) {
            if (in_array($h, $words, true)) {
                return $kind;
            }
        }
        foreach (self::KEYWORDS as $kind => $words) {
            foreach ($words as $word) {
                if (str_contains($h, $word)) {
                    return $kind;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $headers
     * @param  array<string, mixed>  $given
     * @return array{date_column: int|null, description_column: int|null, amount_column: int|null, debit_column: int|null, credit_column: int|null, invert: bool}
     */
    private function resolveMapping(array $headers, array $given): array
    {
        $guess = ['date' => null, 'description' => null, 'amount' => null, 'debit' => null, 'credit' => null];
        foreach ($headers as $i => $header) {
            $kind = $this->kindOf($header);
            if ($kind !== null && $guess[$kind] === null) {
                $guess[$kind] = $i;
            }
        }

        $pick = function (string $key, string $kind) use ($given, $guess, $headers): ?int {
            if (array_key_exists($key, $given)) {
                $value = $given[$key];

                return $value !== null && isset($headers[(int) $value]) ? (int) $value : null;
            }

            return $guess[$kind];
        };

        $mapping = [
            'date_column' => $pick('date_column', 'date'),
            'description_column' => $pick('description_column', 'description'),
            'amount_column' => $pick('amount_column', 'amount'),
            'debit_column' => $pick('debit_column', 'debit'),
            'credit_column' => $pick('credit_column', 'credit'),
            'invert' => (bool) ($given['invert'] ?? false),
        ];

        // Tek tutar sütunu varsa borç/alacak tahmini kullanılmaz (aynı sütunu iki kez okumamak için).
        if ($mapping['amount_column'] !== null && ! array_key_exists('debit_column', $given) && ! array_key_exists('credit_column', $given)) {
            $mapping['debit_column'] = null;
            $mapping['credit_column'] = null;
        }

        return $mapping;
    }

    /**
     * En çok değeri çözen biçim; eşitlikte listedeki sıra (gün önce) kazanır.
     * Tek bir bozuk tarih bütün sütunu düşürmez, o satır hatalı görünür.
     *
     * Ekstrede aynı gün defalarca geçer: biçimler yalnızca farklı değerlerde
     * denenir, her değer kaç kez geçtiğiyle sayılır. Tarih şekline uymayan
     * değer (ör. "Toplam") hiçbir biçimle denenmez.
     *
     * @param  array<int, string>  $values
     */
    private function dateFormat(array $values): ?string
    {
        $counts = [];
        foreach ($values as $value) {
            $token = $this->dateToken($value);
            if ($token !== '' && preg_match('/^\d{1,4}[.\/-]\d{1,2}[.\/-]\d{1,4}$/', $token) === 1) {
                $counts[$token] = ($counts[$token] ?? 0) + 1;
            }
        }
        if ($counts === []) {
            return null;
        }

        $best = null;
        $bestCount = 0;
        foreach (self::DATE_FORMATS as $format) {
            $count = 0;
            foreach ($counts as $token => $n) {
                if ($this->parseDate((string) $token, $format) !== null) {
                    $count += $n;
                }
            }
            if ($count > $bestCount) {
                [$best, $bestCount] = [$format, $count];
            }
        }

        return $best;
    }

    /** "15.03.2026 14:22" → "15.03.2026". */
    private function dateToken(string $value): string
    {
        return explode(' ', trim($value))[0];
    }

    /**
     * Biçime tam uyan tarih (Y-m-d) ya da null. Sonuç ayrıştırma boyunca akılda
     * tutulur: biçim seçerken çözülen değer satırlarda yeniden çözülmez.
     */
    private function parseDate(string $value, string $format): ?string
    {
        $key = $format.'|'.$value;
        if (array_key_exists($key, $this->dates)) {
            return $this->dates[$key];
        }

        $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
        $errors = DateTimeImmutable::getLastErrors();
        $ok = $date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && (int) $date->format('Y') >= 1970 && (int) $date->format('Y') <= 2100;

        return $this->dates[$key] = $ok ? $date->format('Y-m-d') : null;
    }

    /**
     * "1.234,56" / "1,234.56" / "-45,90 TL" / "(45.90)" / "45,90-" → işaretli alt birim.
     * Çözülemezse null.
     */
    public function parseAmount(string $value): ?int
    {
        $text = trim($value);
        if ($text === '') {
            return null;
        }

        $negative = str_starts_with($text, '-') || str_ends_with($text, '-')
            || (str_starts_with($text, '(') && str_ends_with($text, ')'));
        $text = (string) preg_replace('/[^\d.,]/u', '', $text);
        if ($text === '' || ! preg_match('/\d/', $text)) {
            return null;
        }

        $lastDot = strrpos($text, '.');
        $lastComma = strrpos($text, ',');

        if ($lastDot !== false && $lastComma !== false) {
            $decimal = $lastDot > $lastComma ? '.' : ',';
        } elseif ($lastDot !== false || $lastComma !== false) {
            $sep = $lastDot !== false ? '.' : ',';
            $after = strlen($text) - (int) strrpos($text, $sep) - 1;
            // Tek ayraç ve ardında tam üç basamak: binlik ("1.234"); aksi hâlde ondalık.
            $decimal = (substr_count($text, $sep) === 1 && $after !== 3) ? $sep : null;
        } else {
            $decimal = null;
        }

        if ($decimal === null) {
            $integer = str_replace(['.', ','], '', $text);
            $fraction = '';
        } else {
            $pos = (int) strrpos($text, $decimal);
            $integer = str_replace(['.', ','], '', substr($text, 0, $pos));
            $fraction = substr($text, $pos + 1);
        }

        if (strlen($fraction) > 2 || strlen($integer) > 12) {
            return null;
        }

        $minor = (int) ($integer === '' ? '0' : $integer) * 100 + (int) str_pad($fraction, 2, '0');

        return $negative ? -$minor : $minor;
    }

    /**
     * @param  list<string>  $cells
     * @param  array{date_column: int|null, description_column: int|null, amount_column: int|null, debit_column: int|null, credit_column: int|null, invert: bool}  $m
     * @return array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null}
     */
    private function row(int $line, array $cells, array $m, ?string $dateFormat): array
    {
        $row = ['line' => $line, 'date' => null, 'description' => null, 'type' => null, 'amount' => null, 'error' => null];

        $description = $m['description_column'] !== null ? trim($cells[$m['description_column']] ?? '') : '';
        $row['description'] = $description === '' ? null : mb_substr((string) preg_replace('/\s+/', ' ', $description), 0, 255);

        $rawDate = $m['date_column'] !== null ? $this->dateToken($cells[$m['date_column']] ?? '') : '';
        $row['date'] = $dateFormat !== null && $rawDate !== '' ? $this->parseDate($rawDate, $dateFormat) : null;

        $minor = null;
        if ($m['amount_column'] !== null) {
            $minor = $this->parseAmount($cells[$m['amount_column']] ?? '');
        } elseif ($m['debit_column'] !== null || $m['credit_column'] !== null) {
            $debit = $m['debit_column'] !== null ? $this->parseAmount($cells[$m['debit_column']] ?? '') : null;
            $credit = $m['credit_column'] !== null ? $this->parseAmount($cells[$m['credit_column']] ?? '') : null;
            if ($debit !== null && $debit !== 0) {
                $minor = -abs($debit);
            } elseif ($credit !== null) {
                $minor = abs($credit);
            } else {
                $minor = $debit;
            }
        }

        if ($minor !== null && $m['invert']) {
            $minor = -$minor;
        }

        if ($minor !== null && $minor !== 0) {
            $row['type'] = $minor < 0 ? 'expense' : 'income';
            $abs = abs($minor);
            $row['amount'] = intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
        }

        $row['error'] = match (true) {
            $m['date_column'] === null || ($m['amount_column'] === null && $m['debit_column'] === null && $m['credit_column'] === null) => 'columns_missing',
            $row['date'] === null => 'date_invalid',
            $minor === null => 'amount_invalid',
            $minor === 0 => 'amount_zero',
            default => null,
        };

        return $row;
    }
}
