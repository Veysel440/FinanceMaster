<?php

namespace App\Services\Export;

use RuntimeException;
use ZipArchive;

/**
 * İşlemleri Excel (.xlsx, Office Open XML) dosyası olarak yazar; dış kütüphane
 * kullanmaz.
 *
 * - Satırlar geçici bir XML dosyasına akıtılır, sonra ZIP'e eklenir: bellek
 *   satır sayısıyla büyümez.
 * - Tarih gerçek tarih hücresi (Excel seri günü), tutar gerçek sayı hücresidir;
 *   dosya hangi dilde açılırsa açılsın toplanabilir, süzülebilir.
 * - Metin "satır içi dize" (inlineStr) olarak yazılır: Excel bunu hiçbir zaman
 *   formül olarak çalıştırmaz, bu yüzden metin değiştirilmez. XML 1.0'da
 *   geçersiz denetim karakterleri atılır (aksi hâlde dosya açılmaz).
 * - Başlık satırı kalın ve dondurulmuş, süzgeç açık.
 */
final class XlsxWriter
{
    private const STYLE_HEADER = 1;

    private const STYLE_DATE = 2;

    private const STYLE_AMOUNT = 3;

    /** Sütun genişlikleri (karakter): Tarih, Tür, Açıklama, Kategori, Hesap, Tutar, Para birimi, Kaynak. */
    private const WIDTHS = [12, 9, 42, 20, 22, 14, 12, 13];

    public function __construct(private string $locale) {}

    /**
     * @param  iterable<ExportRow>  $rows
     * @return int Yazılan işlem sayısı.
     */
    public function write(string $path, iterable $rows): int
    {
        $labels = TransactionExporter::labels($this->locale);
        $sheet = tempnam(sys_get_temp_dir(), 'fm-sheet-');
        if ($sheet === false) {
            throw new RuntimeException('Geçici dosya açılamadı.');
        }

        try {
            [$count, $shared] = $this->sheet($sheet, $labels, $rows);
            $this->package($path, $sheet, $labels['sheet'], $count, $shared);
        } finally {
            @unlink($sheet);
        }

        return $count;
    }

    /**
     * Sayfa XML'i elle, satır satır yazılır: hücre başına XMLWriter çağrısı
     * (50 bin satırda ~3 milyon çağrı) yerine satır başına bir dize. Metin
     * clean() + htmlspecialchars ile kaçışlanır; geri kalan her şey (tarih
     * seri günü, ondalık tutar, hücre adresi) uygulamanın ürettiği değerdir.
     *
     * Az sayıda farklı değeri olan sütunlar (tür, kategori, hesap, para birimi,
     * kaynak) paylaşılan dize tablosuna yazılır, hücrede yalnızca sıra numarası
     * kalır: sayfa XML'i yarıya iner, sıkıştırma (sürenin çoğu) o kadar kısalır.
     * Açıklamalar çoğunlukla tektir, satır içinde kalır.
     *
     * @param  array{sheet: string, headers: list<string>, types: array<string, string>, sources: array<string, string>}  $labels
     * @param  iterable<ExportRow>  $rows
     * @return array{0: int, 1: list<string>} İşlem sayısı ve paylaşılan dizeler (temizlenmiş, kaçışlanmamış).
     */
    private function sheet(string $file, array $labels, iterable $rows): array
    {
        $out = fopen($file, 'wb');
        if ($out === false) {
            throw new RuntimeException('Sayfa dosyası yazılamadı.');
        }

        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<cols>';
        foreach (self::WIDTHS as $i => $width) {
            $head .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$width.'" customWidth="1"/>';
        }
        $head .= '</cols><sheetData><row r="1">';
        foreach ($labels['headers'] as $i => $header) {
            $head .= self::text(chr(65 + $i).'1', $header, self::STYLE_HEADER);
        }
        fwrite($out, $head.'</row>');

        /** @var array<string, int> $index Ham değer → paylaşılan dize sırası. */
        $index = [];
        /** @var list<string> $shared */
        $shared = [];
        // Ham değer → paylaşılan dize sırası; boş ya da temizlenince boş kalan değer için null (hücre yazılmaz).
        $cell = function (?string $value) use (&$index, &$shared): ?int {
            if ($value === null || $value === '') {
                return null;
            }
            if (! isset($index[$value])) {
                $clean = self::clean($value);
                $index[$value] = $clean === '' ? -1 : count($shared);
                if ($clean !== '') {
                    $shared[] = $clean;
                }
            }

            return $index[$value] < 0 ? null : $index[$value];
        };

        $r = 1;
        $buffer = '';
        foreach ($rows as $row) {
            $r++;
            $line = '<row r="'.$r.'"><c r="A'.$r.'" s="'.self::STYLE_DATE.'"><v>'.self::serial($row->date).'</v></c>';
            foreach ([['B', $labels['types'][$row->type] ?? $row->type], ['C', null], ['D', $row->category], ['E', $row->account], ['F', null], ['G', $row->currency], ['H', $labels['sources'][$row->source] ?? $row->source]] as [$col, $value]) {
                if ($col === 'C') {
                    $line .= self::text('C'.$r, $row->description);
                } elseif ($col === 'F') {
                    $line .= '<c r="F'.$r.'" s="'.self::STYLE_AMOUNT.'"><v>'.TransactionExporter::decimal($row->amountMinor).'</v></c>';
                } else {
                    $n = $cell($value);
                    if ($n !== null) {
                        $line .= '<c r="'.$col.$r.'" t="s"><v>'.$n.'</v></c>';
                    }
                }
            }
            $buffer .= $line.'</row>';

            if (strlen($buffer) > 65536) {
                fwrite($out, $buffer);
                $buffer = '';
            }
        }

        fwrite($out, $buffer.'</sheetData><autoFilter ref="A1:H'.$r.'"/></worksheet>');
        if (! fclose($out)) {
            throw new RuntimeException('Sayfa dosyası yazılamadı.');
        }

        return [$r - 1, $shared];
    }

    /** Satır içi metin hücresi; boş metinde hücre yazılmaz. Adres boşsa sonradan at() ile verilir. */
    private static function text(string $ref, ?string $value, int $style = 0): string
    {
        $value = self::clean($value);
        if ($value === '') {
            return '';
        }

        return '<c r="'.$ref.'" t="inlineStr"'.($style !== 0 ? ' s="'.$style.'"' : '').'>'
            .'<is><t xml:space="preserve">'.htmlspecialchars($value, ENT_XML1 | ENT_NOQUOTES, 'UTF-8').'</t></is></c>';
    }

    /** XML 1.0'da geçersiz karakterleri atar; bozuk UTF-8 boş metin olur. */
    public static function clean(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);
    }

    /**
     * YYYY-MM-DD → Excel seri günü (1900 tarih sistemi, 1899-12-30 = 0).
     * Tam sayı aritmetiği, saat dilimi yok (H. Hinnant, days_from_civil).
     */
    public static function serial(string $date): int
    {
        $y = (int) substr($date, 0, 4);
        $m = (int) substr($date, 5, 2);
        $d = (int) substr($date, 8, 2);
        $y -= $m <= 2 ? 1 : 0;
        $era = intdiv($y >= 0 ? $y : $y - 399, 400);
        $yoe = $y - $era * 400;
        $doy = intdiv(153 * ($m + ($m > 2 ? -3 : 9)) + 2, 5) + $d - 1;
        $doe = $yoe * 365 + intdiv($yoe, 4) - intdiv($yoe, 100) + $doy;

        // 1970-01-01'den gün sayısı + 1970-01-01'in seri günü (25569).
        return $era * 146097 + $doe - 719468 + 25569;
    }

    /** @param  list<string>  $shared */
    private function package(string $path, string $sheet, string $sheetName, int $count, array $shared): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Excel dosyası oluşturulamadı.');
        }

        $name = htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $last = $count + 1;

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$name.'" sheetId="1" r:id="rId1"/></sheets>'
            .'<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\''.$name.'\'!$A$1:$H$'.$last.'</definedName></definedNames>'
            .'</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="14" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>');
        $sst = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" uniqueCount="'.count($shared).'">';
        foreach ($shared as $value) {
            $sst .= '<si><t xml:space="preserve">'.htmlspecialchars($value, ENT_XML1 | ENT_NOQUOTES, 'UTF-8').'</t></si>';
        }
        $zip->addFromString('xl/sharedStrings.xml', $sst.'</sst>');
        $zip->addFile($sheet, 'xl/worksheets/sheet1.xml');
        // libzip'in varsayılanı en yüksek düzey: 50 bin satırda ~750 ms. Düzey 1
        // aynı sayfayı ~55 ms'de sıkıştırır, dosya yalnızca ~%25 büyür.
        $zip->setCompressionName('xl/worksheets/sheet1.xml', ZipArchive::CM_DEFLATE, 1);

        if (! $zip->close()) {
            throw new RuntimeException('Excel dosyası yazılamadı.');
        }
    }
}
