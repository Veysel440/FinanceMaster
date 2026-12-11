<?php

namespace Tests\Support;

/**
 * Testler için küçük PDF'ler üretir: metin parçaları verilen konumlara
 * yazılır (Helvetica, WinAnsi). Gerçek ekstre depoya girmez; bütün örnekler
 * sahte verilerle buradan üretilir.
 */
class PdfFactory
{
    /**
     * Satır satır ekstre: her satır [x => metin] eşlemesidir, satırlar
     * yukarıdan aşağı $leading aralıkla dizilir. Sayfa başına $perPage satır.
     *
     * @param  list<array<int, string>>  $lines
     */
    public static function statement(array $lines, int $perPage = 45, float $leading = 14, bool $compress = true): string
    {
        $pages = [];
        foreach (array_chunk($lines, $perPage) as $chunk) {
            $items = [];
            $y = 800;
            foreach ($chunk as $cells) {
                foreach ($cells as $x => $text) {
                    $items[] = ['x' => (float) $x, 'y' => $y, 'text' => $text];
                }
                $y -= $leading;
            }
            $pages[] = $items;
        }

        return self::make($pages, $compress);
    }

    /**
     * @param  list<list<array{x: float, y: float, text: string}>>  $pages
     * @param  string  $trailerExtra  Ör. şifreli belgeyi taklit etmek için "/Encrypt 99 0 R".
     */
    public static function make(array $pages, bool $compress = true, string $trailerExtra = ''): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

        $kids = [];
        $next = 4;
        foreach ($pages as $items) {
            $content = '';
            foreach ($items as $item) {
                $text = self::escape((string) mb_convert_encoding($item['text'], 'Windows-1252', 'UTF-8'));
                $content .= sprintf("BT /F1 9 Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n", $item['x'], $item['y'], $text);
            }
            $contentId = $next++;
            $pageId = $next++;
            $objects[$contentId] = self::stream($content, $compress);
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contentId} 0 R >>";
            $kids[] = "{$pageId} 0 R";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';

        return self::assemble($objects, $trailerExtra);
    }

    /** Ham nesnelerle PDF (bozuk ya da kötü niyetli belge denemeleri için). */
    public static function withStreams(array $rawStreams, bool $compress = true): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R >>',
            4 => self::stream("BT ET\n", $compress),
        ];
        $id = 5;
        foreach ($rawStreams as $data) {
            $objects[$id++] = self::stream($data, $compress);
        }

        return self::assemble($objects);
    }

    /**
     * Açıldığında $inflatedBytes bayt sıfır veren tek akışlı PDF (sıkıştırma
     * bombası). Veri bellekte kurulmaz, 1 MB'lık parçalarla sıkıştırılır.
     */
    public static function bomb(int $inflatedBytes): string
    {
        $context = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 9]);
        $chunk = str_repeat("\0", 1024 * 1024);
        $compressed = '';
        for ($left = $inflatedBytes; $left > 0; $left -= strlen($chunk)) {
            $compressed .= deflate_add($context, $left >= strlen($chunk) ? $chunk : substr($chunk, 0, $left), ZLIB_NO_FLUSH);
        }
        $compressed .= deflate_add($context, '', ZLIB_FINISH);

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R >>',
            4 => self::stream("BT ET\n", false),
            5 => '<< /Length '.strlen($compressed)." /Filter /FlateDecode >>\nstream\n{$compressed}\nendstream",
        ];

        return self::assemble($objects);
    }

    /**
     * Kendini çağıran Form XObject'li PDF (GHSA-2fjp-6r8q-fg35). Sayfada bir
     * metin satırı ve /X1 Do var; X1 kendi kaynaklarında yine /X1'i çağırır.
     * $cycle true ise X1 → X2 → X1 karşılıklı döngüsü kurulur.
     */
    public static function selfInvokingForm(bool $cycle = false, bool $compress = true): string
    {
        $text = "BT /F1 9 Tf 1 0 0 1 40 800 Tm (01.03.2026) Tj ET\n";
        $form = fn (string $target, string $body) => '<< /Type /XObject /Subtype /Form /BBox [0 0 595 842] '
            ."/Resources << /Font << /F1 3 0 R >> /XObject << /X1 {$target} 0 R >> >>"
            .substr(self::stream($body, $compress), 2);

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [4 0 R] /Count 1 >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> /XObject << /X1 6 0 R >> >> /Contents 5 0 R >>',
            5 => self::stream($text."/X1 Do\n", $compress),
            6 => $form($cycle ? '7' : '6', $text."/X1 Do\n"),
        ];
        if ($cycle) {
            $objects[7] = $form('6', $text."/X1 Do\n");
        }

        return self::assemble($objects);
    }

    /**
     * Döngüsüz Form XObject zinciri: sayfa X1'i, her Form bir sonrakini
     * $calls kez çağırır, sonuncusu yalnızca metin yazar. Döngü yoktur;
     * derinlik ve yayılma sınırlarını sınamak için.
     */
    public static function formChain(int $depth, int $calls = 1, bool $compress = true): string
    {
        $text = "BT /F1 9 Tf 1 0 0 1 40 800 Tm (01.03.2026) Tj ET\n";
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [4 0 R] /Count 1 >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> /XObject << /X1 6 0 R >> >> /Contents 5 0 R >>',
            5 => self::stream($text."/X1 Do\n", $compress),
        ];
        for ($i = 0; $i < $depth; $i++) {
            $id = 6 + $i;
            $last = $i === $depth - 1;
            $resources = $last ? '/Font << /F1 3 0 R >>' : '/Font << /F1 3 0 R >> /XObject << /X1 '.($id + 1).' 0 R >>';
            $body = $text.($last ? '' : str_repeat("/X1 Do\n", $calls));
            $objects[$id] = "<< /Type /XObject /Subtype /Form /BBox [0 0 595 842] /Resources << {$resources} >>".substr(self::stream($body, $compress), 2);
        }

        return self::assemble($objects);
    }

    private static function stream(string $data, bool $compress): string
    {
        if ($compress) {
            $data = (string) gzcompress($data, 9);

            return '<< /Length '.strlen($data)." /Filter /FlateDecode >>\nstream\n{$data}\nendstream";
        }

        return '<< /Length '.strlen($data)." >>\nstream\n{$data}\nendstream";
    }

    /** @param  array<int, string>  $objects */
    private static function assemble(array $objects, string $trailerExtra = ''): string
    {
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $size = max(array_keys($objects)) + 1;
        $xref = strlen($pdf);
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($i = 1; $i < $size; $i++) {
            $pdf .= isset($offsets[$i]) ? sprintf("%010d 00000 n \n", $offsets[$i]) : "0000000000 65535 f \n";
        }

        return $pdf."trailer\n<< /Size {$size} /Root 1 0 R {$trailerExtra}>>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }
}
