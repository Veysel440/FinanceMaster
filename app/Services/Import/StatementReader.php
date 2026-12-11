<?php

namespace App\Services\Import;

use App\Models\Account;
use App\Services\Import\Isolation\ParserBusy;
use App\Services\Import\Isolation\ParseSlots;
use App\Services\Import\Pdf\PdfGuard;
use App\Services\Import\Pdf\SandboxedPdfExtractor;
use App\Services\Import\Templates\TemplateBook;
use App\Services\Import\Xlsx\XlsxTableReader;

/**
 * Ekstre dosyasını okur (ADR 0009, ADR 0020, ADR 0030): biçimi (CSV, PDF,
 * Excel) içeriğinden anlar
 * (uzantıya ya da istemcinin bildirdiği türe güvenilmez), hücre tablosunu
 * çıkarır, sütun eşlemesini seçer ve satırları okur.
 *
 * Ayrıştırma (ADR 0031): tüm kullanıcılar için aynı anda en fazla N dosya
 * (ParseSlots); PDF ayrı bir PHP sürecinde, Excel ve CSV bu süreçte
 * ayrıştırılır (ölçüm ve gerekçe ADR'de).
 *
 * Eşleme önceliği: istekte açıkça verilen eşleme → kullanıcının öğrenilmiş
 * şablonu → hazır banka şablonu → benzer şablon → başlık adlarından tahmin.
 */
class StatementReader
{
    /** CSV için en fazla dosya boyutu (PDF ve Excel'in sınırı istekte, 4 MB). */
    public const MAX_CSV_BYTES = 2 * 1024 * 1024;

    public function __construct(
        private StatementParser $parser,
        private SandboxedPdfExtractor $pdf,
        private TemplateBook $templates,
        private XlsxTableReader $xlsx,
        private ParseSlots $slots,
    ) {}

    /**
     * @param  array<string, mixed>  $mapping  İstekteki eşleme alanları (verilmeyen anahtar yoktur).
     * @return array{source: 'csv'|'pdf'|'xlsx', headers: list<string>, mapping: array{date_column: int|null, description_column: int|null, amount_column: int|null, debit_column: int|null, credit_column: int|null, invert: bool}, date_format: string|null, rows: list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null}>, truncated: bool, template: array{source: 'manual'|'user'|'bank'|'similar'|'guess', id: int|null, name: string|null}, statement: array{total_due: string|null, previous: string|null, rows_net: string, difference: string|null}|null}
     *
     * @throws InvalidStatementFile
     * @throws ParserBusy Tüm ayrıştırma yuvaları doluysa (503, Retry-After).
     */
    public function read(string $bytes, Account $account, array $mapping): array
    {
        $source = match (true) {
            PdfGuard::isPdf($bytes) => 'pdf',
            // ZIP (.xlsx) ya da OLE (.xls, parolalı .xlsx): Excel okuyucusu karar verir.
            XlsxTableReader::isZip($bytes), XlsxTableReader::isOle($bytes) => 'xlsx',
            default => 'csv',
        };
        $isPdf = $source === 'pdf';
        if ($source === 'csv' && strlen($bytes) > self::MAX_CSV_BYTES) {
            throw new InvalidStatementFile(InvalidStatementFile::CSV_TOO_LARGE);
        }

        $summary = null;
        // Yuva yalnızca dosyanın tabloya çevrilmesi boyunca tutulur.
        $table = $this->slots->run(function () use ($source, $bytes, &$summary): array {
            if ($source === 'pdf') {
                ['table' => $table, 'summary' => $summary] = $this->pdf->extract($bytes);

                return $table;
            }

            return $source === 'xlsx' ? $this->xlsx->table($bytes) : $this->parser->csvTable($bytes);
        });

        $header = $this->parser->locateHeader($table);
        $template = ['source' => 'guess', 'id' => null, 'name' => null];

        if ($mapping !== []) {
            $template['source'] = 'manual';
        } elseif (($found = $this->templates->find($account->user_id, $header[1], $account->isCreditCard(), $isPdf && $account->isCreditCard())) !== null) {
            $template = ['source' => $found['source'], 'id' => $found['id'], 'name' => $found['name']];
            $mapping = $found['mapping'];
        } elseif ($isPdf) {
            // Kart PDF'inde harcamalar artı yazılır.
            $mapping = ['invert' => $account->isCreditCard()];
        }

        $result = $this->parser->parseTable($table, $mapping, $header);

        return [
            'source' => $source,
            ...$result,
            'template' => $template,
            'statement' => $summary === null ? null : $this->reconcile($summary, $result),
        ];
    }

    /**
     * Ekstre özetiyle satırları karşılaştırır: dönem borcu − önceki dönem borcu
     * = harcamalar − ödemeler/iadeler olmalı. Satırlar kesildiyse karşılaştırılmaz.
     *
     * @param  array{total_due: int|null, previous: int|null}  $summary
     * @param  array{rows: list<array{type: string|null, amount: string|null, error: string|null}>, truncated: bool}  $result
     * @return array{total_due: string|null, previous: string|null, rows_net: string, difference: string|null}|null
     */
    private function reconcile(array $summary, array $result): ?array
    {
        if ($summary['total_due'] === null && $summary['previous'] === null) {
            return null;
        }

        $net = 0;
        foreach ($result['rows'] as $row) {
            if ($row['error'] === null && $row['amount'] !== null) {
                $minor = (int) str_replace('.', '', $row['amount']); // her zaman "123.45" biçiminde
                $net += $row['type'] === 'expense' ? $minor : -$minor;
            }
        }

        $difference = $summary['total_due'] === null || $result['truncated'] ? null
            : $summary['total_due'] - ($summary['previous'] ?? 0) - $net;

        return [
            'total_due' => self::decimal($summary['total_due']),
            'previous' => self::decimal($summary['previous']),
            'rows_net' => (string) self::decimal($net),
            'difference' => self::decimal($difference),
        ];
    }

    private static function decimal(?int $minor): ?string
    {
        if ($minor === null) {
            return null;
        }
        $abs = abs($minor);

        return ($minor < 0 ? '-' : '').intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }
}
