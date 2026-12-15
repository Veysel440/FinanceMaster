<?php

namespace App\Services\Import\Pdf;

use App\Services\Import\InvalidStatementFile;
use App\Services\Import\Isolation\IsolatedPhp;
use App\Services\Import\Isolation\WorkerFailed;
use App\Services\Import\StatementParser;
use Illuminate\Support\Facades\Log;
use JsonException;

/**
 * PDF ekstreyi ayrı bir PHP sürecinde ayrıştırır (ADR 0031). PDF ayrıştırıcı
 * üçüncü taraf koddur ve geçmişte (GHSA-2fjp-6r8q-fg35) tek bir dosyayla
 * süreci bellek taşmasıyla düşürebiliyordu; benzer bir hata artık yalnızca
 * alt süreci öldürür, kullanıcı 422 alır, web süreci etkilenmez.
 *
 * Sonuç PdfStatementExtractor::extract ile aynıdır; alt sürecin çıktısı
 * güvenilmez veri sayılır ve biçimi tek tek doğrulanır.
 */
class SandboxedPdfExtractor
{
    /** Tablo: başlık + en fazla MAX_ROWS + 1 satır (kesilme işareti için). */
    private const MAX_TABLE_ROWS = StatementParser::MAX_ROWS + 2;

    /** Hücre en fazla 1024 bayt (PdfStatementExtractor::MAX_CELL); pay bırakılır. */
    private const MAX_CELL_BYTES = 4096;

    public function __construct(
        private PdfGuard $guard,
        private IsolatedPhp $php,
        private string $script,
        private string $memoryLimit,
        private float $timeoutSeconds,
        private int $maxOutputBytes,
    ) {}

    /**
     * @return array{table: list<list<string>>, summary: array{total_due: int|null, previous: int|null}}
     *
     * @throws InvalidStatementFile
     */
    public function extract(string $bytes): array
    {
        // Ucuz denetimler (şifre, sıkıştırma bombası, akış sayısı) süreç
        // başlatmadan önce burada; alt süreç aynısını yeniden yapar.
        $this->guard->check($bytes);

        try {
            $output = $this->php->run($this->script, $bytes, $this->memoryLimit, $this->timeoutSeconds, $this->maxOutputBytes, $this->allowedPaths(), [(string) $this->maxOutputBytes]);
        } catch (WorkerFailed $e) {
            // Yalnızca işletim bilgisi: dosya içeriği ve alt sürecin çıktısı yazılmaz.
            Log::warning('PDF_WORKER_FAILED', $e->context());

            throw new InvalidStatementFile(match ($e->reason) {
                WorkerFailed::UNAVAILABLE => InvalidStatementFile::PDF_UNAVAILABLE,
                WorkerFailed::CRASHED, WorkerFailed::BAD_OUTPUT => InvalidStatementFile::PDF_UNREADABLE,
                default => InvalidStatementFile::PDF_TOO_COMPLEX,
            });
        }

        return $this->decode($output);
    }

    /**
     * @return array{table: list<list<string>>, summary: array{total_due: int|null, previous: int|null}}
     *
     * @throws InvalidStatementFile
     */
    private function decode(string $output): array
    {
        try {
            $data = json_decode($output, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->badOutput();
        }
        if (! is_array($data) || ! isset($data['ok'])) {
            return $this->badOutput();
        }

        if ($data['ok'] === false) {
            $reason = $data['reason'] ?? null;

            throw new InvalidStatementFile(is_string($reason) && in_array($reason, self::REASONS, true) ? $reason : InvalidStatementFile::PDF_UNREADABLE);
        }

        $table = $data['table'] ?? null;
        $summary = $data['summary'] ?? null;
        if ($data['ok'] !== true || ! is_array($table) || ! array_is_list($table) || count($table) > self::MAX_TABLE_ROWS || ! is_array($summary)) {
            return $this->badOutput();
        }
        foreach ($table as $row) {
            if (! is_array($row) || ! array_is_list($row) || count($row) > StatementParser::MAX_COLUMNS) {
                return $this->badOutput();
            }
            foreach ($row as $cell) {
                if (! is_string($cell) || strlen($cell) > self::MAX_CELL_BYTES) {
                    return $this->badOutput();
                }
            }
        }

        $clean = [];
        foreach (['total_due', 'previous'] as $key) {
            $value = $summary[$key] ?? null;
            if ($value !== null && ! is_int($value)) {
                return $this->badOutput();
            }
            $clean[$key] = $value;
        }

        /** @var list<list<string>> $table */
        return ['table' => $table, 'summary' => $clean];
    }

    /** @throws InvalidStatementFile */
    private function badOutput(): never
    {
        Log::warning('PDF_WORKER_FAILED', ['reason' => WorkerFailed::BAD_OUTPUT]);

        throw new InvalidStatementFile(InvalidStatementFile::PDF_UNREADABLE);
    }

    /** Alt sürecin bildirebileceği nedenler: yalnızca PDF ile ilgili olanlar. */
    private const REASONS = [
        InvalidStatementFile::PDF_UNREADABLE,
        InvalidStatementFile::PDF_ENCRYPTED,
        InvalidStatementFile::PDF_TOO_COMPLEX,
        InvalidStatementFile::PDF_TOO_MANY_PAGES,
        InvalidStatementFile::PDF_NO_TEXT,
        InvalidStatementFile::TOO_MANY_COLUMNS,
    ];

    /**
     * Betik, otomatik yükleyici ve sınıflar okunabilir; .env, storage ve
     * diğer her şey kapalı.
     *
     * @return list<string>
     */
    private function allowedPaths(): array
    {
        return [dirname($this->script), base_path('vendor'), app_path()];
    }
}
