<?php

namespace App\Services\Export;

/**
 * İşlemleri CSV olarak yazar (RFC 4180: tırnaklama, CRLF satır sonu).
 *
 * - UTF-8 ve BOM: Excel Türkçe karakterleri doğru açar.
 * - Ayraç dile göre: Türkçe Excel'in liste ayracı noktalı virgül, ondalığı
 *   virgüldür ("-349,99"); İngilizcede virgül ve nokta. Böylece dosya çift
 *   tıklamayla sütunlara doğru ayrılır. Uygulamanın içe aktarıcısı ikisini de
 *   okur: dışa aktarılan dosya geri yüklenebilir.
 * - Formül enjeksiyonu (CSV injection): kullanıcının yazdığı metin "=", "+",
 *   "-", "@", sekme ya da satır başıyla başlıyorsa önüne kesme işareti
 *   konur; tablo programı hücreyi formül olarak çalıştırmaz. Tutar ve tarih
 *   sütunları uygulamanın ürettiği değerlerdir, dokunulmaz.
 */
final class CsvWriter
{
    private const BOM = "\xEF\xBB\xBF";

    private string $delimiter;

    private string $decimal;

    public function __construct(private string $locale)
    {
        [$this->delimiter, $this->decimal] = $locale === 'en' ? [',', '.'] : [';', ','];
    }

    /**
     * @param  resource  $out
     * @param  iterable<ExportRow>  $rows
     */
    public function write($out, iterable $rows): int
    {
        $labels = TransactionExporter::labels($this->locale);
        fwrite($out, self::BOM);
        $this->line($out, $labels['headers']);

        $count = 0;
        foreach ($rows as $row) {
            $this->line($out, [
                $row->date,
                $labels['types'][$row->type] ?? $row->type,
                self::guard($row->description),
                self::guard($row->category),
                self::guard($row->account),
                TransactionExporter::decimal($row->amountMinor, $this->decimal),
                $row->currency,
                $labels['sources'][$row->source] ?? $row->source,
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * @param  resource  $out
     * @param  list<string>  $cells
     */
    private function line($out, array $cells): void
    {
        // Kaçış karakteri yok (""): RFC 4180'de tırnak yalnızca çiftlenir.
        fputcsv($out, $cells, $this->delimiter, '"', '', "\r\n");
    }

    /** Hücrenin formül olarak yorumlanmasını engeller (OWASP CSV Injection). */
    public static function guard(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        return in_array($text[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true) ? "'".$text : $text;
    }
}
