<?php

namespace App\Services\Import\Xlsx;

use App\Services\Import\InvalidStatementFile;
use App\Services\Import\Isolation\ImportTempFiles;
use App\Services\Import\StatementParser;
use Closure;
use Throwable;
use XMLReader;
use ZipArchive;

/**
 * Excel (.xlsx) ekstresini CSV ile aynı hücre tablosuna çevirir (ADR 0030);
 * başlık, eşleme, tarih ve tutar çözümü ortak ayrıştırıcıda kalır.
 *
 * Dış kütüphane kullanılmaz. .xlsx bir ZIP içinde XML dosyalarıdır ve
 * güvenilmeyen girdidir:
 *
 * - Sıkıştırma bombası: bir parçadan en fazla MAX_PART_BYTES okunur (açılan
 *   bayt sayılarak, belleğe bundan fazlası alınmaz), arşivde en fazla
 *   MAX_ENTRIES dosya olabilir.
 * - XML saldırıları: DOCTYPE içeren parça reddedilir (dış varlık/XXE ve
 *   varlık patlaması tanımı DOCTYPE'ta yapılır); ağ erişimi kapalı, varlık
 *   yerine koyma açılmaz; libxml'in metin düğümü sınırı (10 MB) yükseltilmez.
 * - Kaynak: CSV'deki gibi en fazla 50 sütun, satır başına 4096 bayt ve ilk
 *   başlık arama + 2000 veri satırı okunur; paylaşılan dize sayısı sınırlı.
 * - Parolalı .xlsx ve eski .xls ikisi de OLE kapsayıcısıdır: ayrı bir
 *   mesajla reddedilir.
 *
 * Hücre değerleri: tarih biçimli sayı hücresi "Y-m-d" olur (1900 ve 1904
 * tarih sistemleri); diğer sayılar ayrıştırıcının yanlış okuyamayacağı
 * biçimde yazılır ("1234.50", "1.2340"; tek ayraç ve tam üç basamak binlik
 * sanılırdı); metin, paylaşılan dize, satır içi dize, formül sonucu ve
 * mantıksal değerler metin olarak alınır.
 */
final class XlsxTableReader
{
    /** Bir XML parçasından okunacak en fazla açılmış bayt. */
    public const MAX_PART_BYTES = 16 * 1024 * 1024;

    public const MAX_ENTRIES = 500;

    public const MAX_SHARED_STRINGS = 200_000;

    private const ZIP_MAGIC = "PK\x03\x04";

    /**
     * Son okunan düğüm. XMLReader'ın özellikleri PHP 8.4'te salt okunurdur;
     * statik analiz onları döngü boyunca sabit sayar. next() her okumada bu
     * alanları yazar, döngüler bunlara bakar.
     */
    private int $type = XMLReader::NONE;

    private string $name = '';

    private bool $empty = false;

    /** @var array<int, array{0: resource, 1: ByteBudget}> Açık okuyucuların akışı ve sayacı. */
    private array $open = [];

    /**
     * Diskteki ham ekstre kopyaları ve onları tutan tanıtıcıları kapatan
     * işlev. finally ölümcül hatada (bellek, süre sınırı) çalışmaz; kapanış
     * işlevi çalışır, önce tanıtıcıları kapatır (Windows açık dosyayı
     * silmez), sonra dosyayı siler.
     *
     * @var array<string, Closure(): void>
     */
    private static array $pending = [];

    private static bool $sweeperRegistered = false;

    private ImportTempFiles $temp;

    public function __construct(?ImportTempFiles $temp = null)
    {
        $this->temp = $temp ?? ImportTempFiles::default();
    }

    private const OLE_MAGIC = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    /** Yerleşik tarih biçimleri (ECMA-376 18.8.30 ve yerel Doğu Asya biçimleri). */
    private const DATE_FORMAT_IDS = [14, 15, 16, 17, 18, 19, 20, 21, 22, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 45, 46, 47, 50, 51, 52, 53, 54, 55, 56, 57, 58];

    public static function isZip(string $bytes): bool
    {
        return str_starts_with($bytes, self::ZIP_MAGIC);
    }

    /** Eski Excel (.xls) ya da parolayla şifrelenmiş .xlsx. */
    public static function isOle(string $bytes): bool
    {
        return str_starts_with($bytes, self::OLE_MAGIC);
    }

    /**
     * @return list<list<string>>
     *
     * @throws InvalidStatementFile
     */
    public function table(string $bytes): array
    {
        if (self::isOle($bytes)) {
            throw new InvalidStatementFile(InvalidStatementFile::XLSX_LEGACY);
        }
        if (! self::isZip($bytes)) {
            throw new InvalidStatementFile(InvalidStatementFile::XLSX_UNREADABLE);
        }

        // Ayrı, 0700 dizinde, 0600 ve kilitli: süre bazlı temizlik etkin dosyaya dokunmaz.
        [$path, $handle] = $this->temp->create();
        $zip = new ZipArchive;
        self::track($path, function () use ($zip, $handle) {
            $this->release($zip);
            if (is_resource($handle)) {
                fclose($handle);
            }
        });
        if (fwrite($handle, $bytes) !== strlen($bytes) || ! fflush($handle) || ! $this->temp->hold($handle)) {
            $this->temp->remove($path, $handle);
            self::discard($path);
            throw new InvalidStatementFile(InvalidStatementFile::XLSX_UNREADABLE);
        }

        $previous = libxml_use_internal_errors(true);
        try {
            if ($zip->open($path, ZipArchive::RDONLY) !== true) {
                throw new InvalidStatementFile(InvalidStatementFile::XLSX_UNREADABLE);
            }
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new InvalidStatementFile(InvalidStatementFile::XLSX_TOO_LARGE);
            }

            return $this->read($zip);
        } finally {
            $this->release($zip);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $this->temp->remove($path, $handle);
            self::discard($path);
        }
    }

    /** Hata ortasında kalan okuyucular ve akışlar: önce onlar, sonra arşiv. */
    private function release(ZipArchive $zip): void
    {
        foreach ($this->open as [$stream]) {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        $this->open = [];
        if ($zip->filename !== '') {
            $zip->close();
        }
    }

    /** @param Closure(): void $release */
    private static function track(string $path, Closure $release): void
    {
        if (! self::$sweeperRegistered) {
            register_shutdown_function(static function (): void {
                foreach (self::$pending as $pending => $close) {
                    try {
                        $close();
                    } catch (Throwable) {
                        // Silmeye yine de geçilir.
                    }
                    @unlink($pending);
                }
                self::$pending = [];
            });
            self::$sweeperRegistered = true;
        }
        self::$pending[$path] = $release;
    }

    private static function discard(string $path): void
    {
        @unlink($path);
        unset(self::$pending[$path]);
    }

    /** @return list<list<string>> */
    private function read(ZipArchive $zip): array
    {
        $workbookPath = $this->officeDocument($zip);
        $base = self::directory($workbookPath);
        [$sheetId, $date1904] = $this->firstSheet($zip, $workbookPath);
        $rels = $this->relationships($zip, $base.'_rels/'.basename($workbookPath).'.rels');

        $sheetPath = isset($rels[$sheetId]) ? self::resolve($base, $rels[$sheetId]['target']) : null;
        if ($sheetPath === null || $zip->locateName($sheetPath) === false) {
            throw new InvalidStatementFile(InvalidStatementFile::XLSX_NO_SHEET);
        }

        $shared = [];
        $styles = [];
        foreach ($rels as $rel) {
            $target = self::resolve($base, $rel['target']);
            if ($target === null) {
                continue;
            }
            if (str_ends_with($rel['type'], '/sharedStrings')) {
                $shared = $this->sharedStrings($zip, $target);
            } elseif (str_ends_with($rel['type'], '/styles')) {
                $styles = $this->dateStyles($zip, $target);
            }
        }

        return $this->sheet($zip, $sheetPath, $shared, $styles, $date1904);
    }

    /** Paketin ana belgesi (_rels/.rels → officeDocument); yoksa xl/workbook.xml. */
    private function officeDocument(ZipArchive $zip): string
    {
        if ($zip->locateName('[Content_Types].xml') === false) {
            throw new InvalidStatementFile(InvalidStatementFile::XLSX_UNREADABLE);
        }
        foreach ($this->relationships($zip, '_rels/.rels') as $rel) {
            if (str_ends_with($rel['type'], '/officeDocument')) {
                $path = self::resolve('', $rel['target']);
                if ($path !== null && $zip->locateName($path) !== false) {
                    return $path;
                }
            }
        }
        if ($zip->locateName('xl/workbook.xml') !== false) {
            return 'xl/workbook.xml';
        }

        throw new InvalidStatementFile(InvalidStatementFile::XLSX_UNREADABLE);
    }

    /**
     * İlk görünür sayfanın ilişki kimliği ve 1904 tarih sistemi.
     *
     * @return array{0: string, 1: bool}
     */
    private function firstSheet(ZipArchive $zip, string $path): array
    {
        $x = $this->open($zip, $path);
        $first = null;
        $visible = null;
        $date1904 = false;
        while ($this->next($x)) {
            if ($this->type !== XMLReader::ELEMENT) {
                continue;
            }
            if ($this->name === 'workbookPr') {
                $value = strtolower((string) $x->getAttribute('date1904'));
                $date1904 = $value === '1' || $value === 'true';
            } elseif ($this->name === 'sheet') {
                $id = (string) $x->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $first ??= $id;
                $state = (string) $x->getAttribute('state');
                if ($visible === null && $state !== 'hidden' && $state !== 'veryHidden') {
                    $visible = $id;
                }
            }
        }
        $this->close($x);

        $id = $visible ?? $first;
        if ($id === null || $id === '') {
            throw new InvalidStatementFile(InvalidStatementFile::XLSX_NO_SHEET);
        }

        return [$id, $date1904];
    }

    /** @return array<string, array{type: string, target: string}> */
    private function relationships(ZipArchive $zip, string $path): array
    {
        if ($zip->locateName($path) === false) {
            return [];
        }
        $x = $this->open($zip, $path);
        $rels = [];
        while ($this->next($x)) {
            if ($this->type === XMLReader::ELEMENT && $this->name === 'Relationship'
                && strtolower((string) $x->getAttribute('TargetMode')) !== 'external') {
                $rels[(string) $x->getAttribute('Id')] = ['type' => (string) $x->getAttribute('Type'), 'target' => (string) $x->getAttribute('Target')];
            }
        }
        $this->close($x);

        return $rels;
    }

    /** @return list<string> */
    private function sharedStrings(ZipArchive $zip, string $path): array
    {
        if ($zip->locateName($path) === false) {
            return [];
        }
        $x = $this->open($zip, $path);
        $strings = [];
        $current = null;
        $phonetic = 0;
        while ($this->next($x)) {
            if ($this->type === XMLReader::ELEMENT) {
                if ($this->name === 'si') {
                    $current = '';
                    if ($this->empty) {
                        $strings[] = '';
                        $current = null;
                    }
                } elseif ($this->name === 'rPh') {
                    // Okunuş (furigana) metni hücre değerine dahil değildir.
                    $phonetic += $this->empty ? 0 : 1;
                } elseif ($this->name === 't' && $current !== null && $phonetic === 0 && ! $this->empty) {
                    $current .= $x->readString();
                }
            } elseif ($this->type === XMLReader::END_ELEMENT) {
                if ($this->name === 'rPh') {
                    $phonetic--;
                } elseif ($this->name === 'si' && $current !== null) {
                    $strings[] = $current;
                    $current = null;
                    if (count($strings) > self::MAX_SHARED_STRINGS) {
                        throw new InvalidStatementFile(InvalidStatementFile::XLSX_TOO_LARGE);
                    }
                }
            }
        }
        $this->close($x);

        return $strings;
    }

    /**
     * Tarih biçimli hücre stilleri: cellXfs sırası → tarih mi.
     *
     * @return array<int, bool>
     */
    private function dateStyles(ZipArchive $zip, string $path): array
    {
        if ($zip->locateName($path) === false) {
            return [];
        }
        $x = $this->open($zip, $path);
        $custom = [];
        $styles = [];
        $inCellXfs = false;
        while ($this->next($x)) {
            if ($this->type === XMLReader::ELEMENT) {
                if ($this->name === 'numFmt') {
                    $custom[(int) $x->getAttribute('numFmtId')] = (string) $x->getAttribute('formatCode');
                } elseif ($this->name === 'cellXfs') {
                    $inCellXfs = ! $this->empty;
                } elseif ($this->name === 'xf' && $inCellXfs) {
                    $id = (int) $x->getAttribute('numFmtId');
                    $styles[] = isset($custom[$id]) ? self::isDateCode($custom[$id]) : in_array($id, self::DATE_FORMAT_IDS, true);
                }
            } elseif ($this->type === XMLReader::END_ELEMENT && $this->name === 'cellXfs') {
                $inCellXfs = false;
            }
        }
        $this->close($x);

        return $styles;
    }

    /** Özel biçim kodu tarih/saat mi: tırnak, kaçış ve köşeli parantez dışında d, m, y, h, s. */
    public static function isDateCode(string $code): bool
    {
        // Yalnızca ilk bölüm (artı sayılar) belirleyicidir.
        $section = explode(';', $code, 2)[0];
        $plain = (string) preg_replace(['/"[^"]*"/', '/\\\\./', '/\[[^\]]*\]/', '/_./', '/\*./'], '', $section);

        return preg_match('/[dmyhs]/i', $plain) === 1;
    }

    /**
     * @param  list<string>  $shared
     * @param  array<int, bool>  $dateStyles
     * @return list<list<string>>
     */
    private function sheet(ZipArchive $zip, string $path, array $shared, array $dateStyles, bool $date1904): array
    {
        $limit = StatementParser::HEADER_SCAN + StatementParser::MAX_ROWS + 1;
        $x = $this->open($zip, $path);
        $table = [];
        $row = null;

        while ($this->next($x)) {
            if ($this->type === XMLReader::END_ELEMENT && $this->name === 'row' && $row !== null) {
                if ($this->keep($row)) {
                    $table[] = $row;
                    if (count($table) >= $limit) {
                        break;
                    }
                }
                $row = null;

                continue;
            }
            if ($this->type !== XMLReader::ELEMENT) {
                continue;
            }
            if ($this->name === 'row') {
                $row = [];
                if ($this->empty) {
                    $row = null;
                }
            } elseif ($this->name === 'c' && $row !== null) {
                $col = self::column((string) $x->getAttribute('r'), count($row));
                $value = $this->empty ? '' : $this->cell($x, $shared, $dateStyles, $date1904);
                if ($value === '') {
                    continue;
                }
                if ($col >= StatementParser::MAX_COLUMNS) {
                    throw new InvalidStatementFile(InvalidStatementFile::TOO_MANY_COLUMNS);
                }
                for ($i = count($row); $i < $col; $i++) {
                    $row[$i] = '';
                }
                $row[$col] = $value;
            }
        }
        $this->close($x);

        return $table;
    }

    /**
     * Hücrenin değeri; okuyucu hücre başında durur, hücre sonunda bırakılır.
     *
     * @param  list<string>  $shared
     * @param  array<int, bool>  $dateStyles
     */
    private function cell(XMLReader $x, array $shared, array $dateStyles, bool $date1904): string
    {
        $type = (string) $x->getAttribute('t');
        $style = (int) $x->getAttribute('s');
        $raw = null;
        $inline = '';
        $phonetic = 0;

        while ($this->next($x)) {
            if ($this->type === XMLReader::END_ELEMENT && $this->name === 'c') {
                break;
            }
            if ($this->type === XMLReader::ELEMENT) {
                if ($this->name === 'v' && ! $this->empty) {
                    $raw = $x->readString();
                } elseif ($this->name === 'rPh') {
                    $phonetic += $this->empty ? 0 : 1;
                } elseif ($this->name === 't' && $phonetic === 0 && ! $this->empty) {
                    $inline .= $x->readString();
                }
            } elseif ($this->type === XMLReader::END_ELEMENT && $this->name === 'rPh') {
                $phonetic--;
            }
        }

        $value = match ($type) {
            's' => $raw !== null && ctype_digit(trim($raw)) ? ($shared[(int) $raw] ?? '') : '',
            'inlineStr' => $inline,
            'str' => (string) $raw,
            'b' => $raw === null ? '' : ($raw === '1' ? 'TRUE' : 'FALSE'),
            'e' => '',
            // ISO 8601 tarih hücresi: tarih kısmı.
            'd' => $raw === null ? '' : substr(trim($raw), 0, 10),
            default => $raw === null ? '' : (($dateStyles[$style] ?? false) && is_numeric($raw)
                ? self::serialToDate((float) $raw, $date1904) : self::number($raw)),
        };

        return trim($value);
    }

    /** Excel seri günü → Y-m-d (saat atılır). Geçersiz aralıkta boş metin. */
    public static function serialToDate(float $serial, bool $date1904 = false): string
    {
        $days = (int) floor($serial);
        // 1900 sisteminde 0 tarih değildir (1900-01-00); 1904 sisteminde 0 = 1904-01-01.
        if ($days < ($date1904 ? 0 : 1) || $days > 2958465) { // 9999-12-31
            return '';
        }
        if ($date1904) {
            $unix = $days - 24107; // 1904-01-01 = 1462 (1900 sisteminde) − 25569
        } else {
            // 1900 sisteminde Excel 1900-02-29'u (60) var sayar; öncesi bir gün kayıktır.
            $unix = $days < 60 ? $days - 25568 : $days - 25569;
        }

        // H. Hinnant, civil_from_days.
        $z = $unix + 719468;
        $era = intdiv($z, 146097); // $z > 0: gün aralığı yukarıda sınırlandı.
        $doe = $z - $era * 146097;
        $yoe = intdiv($doe - intdiv($doe, 1460) + intdiv($doe, 36524) - intdiv($doe, 146096), 365);
        $y = $yoe + $era * 400;
        $doy = $doe - (365 * $yoe + intdiv($yoe, 4) - intdiv($yoe, 100));
        $mp = intdiv(5 * $doy + 2, 153);
        $d = $doy - intdiv(153 * $mp + 2, 5) + 1;
        $m = $mp < 10 ? $mp + 3 : $mp - 9;
        $y += $m <= 2 ? 1 : 0;

        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }

    /**
     * Sayı hücresinin değeri, ayrıştırıcının tek anlamla okuyacağı biçimde:
     * tam sayı ayraçsız, kesirli sayı en az iki ve üçten farklı sayıda ondalıkla.
     * Kayan nokta kalıntısı ("349.99000000000001") atılır.
     */
    public static function number(string $raw): string
    {
        $raw = trim($raw);
        if (! is_numeric($raw)) {
            return $raw;
        }
        $f = (float) $raw;
        if (! is_finite($f)) {
            return '';
        }
        if ($f == floor($f) && abs($f) < 1e15) {
            return sprintf('%.0F', $f);
        }

        $text = rtrim(sprintf('%.10F', round($f, 10)), '0');
        $decimals = strlen($text) - (int) strpos($text, '.') - 1;
        if ($decimals < 2) {
            $text .= str_repeat('0', 2 - $decimals);
        } elseif ($decimals === 3) {
            $text .= '0';
        }

        return $text === '-0.00' ? '0.00' : $text;
    }

    /** "C12" → 2; adres yoksa ya da bozuksa sıradaki sütun. */
    private static function column(string $ref, int $next): int
    {
        if (preg_match('/^([A-Z]{1,3})\d*$/', strtoupper($ref), $m) !== 1) {
            return $next;
        }
        $index = 0;
        foreach (str_split($m[1]) as $char) {
            $index = $index * 26 + ord($char) - 64;
        }

        return $index - 1;
    }

    /**
     * Boş satır atılır; dolu satır CSV'deki kayıt sınırına tabidir.
     *
     * @param  array<int, string>  $row
     */
    private function keep(array $row): bool
    {
        $joined = implode('', $row);
        if ($joined === '') {
            return false;
        }
        if (strlen($joined) + count($row) > StatementParser::MAX_LINE_BYTES) {
            throw new InvalidStatementFile(InvalidStatementFile::LINE_TOO_LONG);
        }

        return true;
    }

    /**
     * Parçayı akış olarak açar: XML okuyucusu veriyi gerektikçe çeker, ZIP
     * de yalnızca o kadarını açar. Sayfada ilk 2000 satıra gelince okuma
     * biter; 50 bin satırlık dosyanın kalanı hiç açılmaz. Açılan bayt
     * ByteLimitFilter ile sayılır, MAX_PART_BYTES'ta akış kesilir.
     */
    private function open(ZipArchive $zip, string $path): XMLReader
    {
        $stream = $zip->getStream($path);
        if ($stream === false) {
            throw new InvalidStatementFile(InvalidStatementFile::XLSX_UNREADABLE);
        }
        $state = new ByteBudget(self::MAX_PART_BYTES);
        ByteLimitFilter::register();
        if (stream_filter_append($stream, ByteLimitFilter::NAME, STREAM_FILTER_READ, $state) === false) {
            fclose($stream);
            throw new InvalidStatementFile(InvalidStatementFile::XLSX_UNREADABLE);
        }

        $x = new XMLReader;
        $uri = XmlStreamWrapper::register($stream);
        // @: açılamazsa uyarı 500'e dönüşmez, dosya aşağıda düzgünce reddedilir.
        $opened = @$x->open($uri, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT);
        XmlStreamWrapper::forget($uri);
        if (! $opened) {
            fclose($stream);
            throw new InvalidStatementFile(InvalidStatementFile::XLSX_UNREADABLE);
        }
        $this->open[spl_object_id($x)] = [$stream, $state];

        return $x;
    }

    private function close(XMLReader $x): void
    {
        $x->close();
        [$stream] = $this->open[spl_object_id($x)] ?? [null];
        unset($this->open[spl_object_id($x)]);
        if (is_resource($stream)) {
            fclose($stream);
        }
    }

    /**
     * Sonraki düğüm. DOCTYPE görülürse dosya reddedilir. XML hatası her zaman
     * dosyayı reddeder: bozuk bir sayfadan yarım tablo dönseydi eksik satırlar
     * fark edilmeden içe aktarılırdı. Sınırda kesilen sayfanın kuyruğuna,
     * gereken satırlar okunduysa hiç gelinmez; gelindiyse dosya çok büyüktür.
     */
    private function next(XMLReader $x): bool
    {
        // libxml hataları içeride toplanır (libxml_use_internal_errors): @ gereksiz.
        $ok = $x->read();
        if (! $ok) {
            $error = libxml_get_last_error();
            libxml_clear_errors();
            if ($error !== false) {
                // Bayt sınırında kesilen akış ya da libxml'in 10 MB'lık metin düğümü sınırı: dosya çok büyük.
                $cut = isset($this->open[spl_object_id($x)]) && $this->open[spl_object_id($x)][1]->cut;
                $huge = str_contains(strtolower($error->message), 'huge');
                throw new InvalidStatementFile($cut || $huge ? InvalidStatementFile::XLSX_TOO_LARGE : InvalidStatementFile::XLSX_UNREADABLE);
            }

            return false;
        }
        if ($x->nodeType === XMLReader::DOC_TYPE) {
            throw new InvalidStatementFile(InvalidStatementFile::XLSX_UNREADABLE);
        }
        $this->type = $x->nodeType;
        $this->name = $x->localName;
        $this->empty = $x->isEmptyElement;

        return true;
    }

    private static function directory(string $path): string
    {
        $dir = dirname($path);

        return $dir === '.' || $dir === '' ? '' : $dir.'/';
    }

    /** İlişki hedefini arşiv içi yola çevirir; arşivin dışına çıkan yol reddedilir. */
    private static function resolve(string $base, string $target): ?string
    {
        if ($target === '' || str_contains($target, ':') || str_contains($target, '\\')) {
            return null;
        }
        $path = str_starts_with($target, '/') ? substr($target, 1) : $base.$target;
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if ($parts === []) {
                    return null;
                }
                array_pop($parts);

                continue;
            }
            $parts[] = $part;
        }

        return $parts === [] ? null : implode('/', $parts);
    }
}
