<?php

namespace App\Http\Controllers\Api\Import;

use App\Actions\Import\ImportTransactions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Import\PreviewImportRequest;
use App\Http\Requests\Import\StoreImportRequest;
use App\Http\Resources\Import\ImportPreviewResource;
use App\Models\Account;
use App\Services\Import\ImportPreview;
use App\Services\Import\InvalidStatementFile;
use App\Services\Import\Pdf\PdfStatementExtractor;
use App\Services\Import\StatementParser;
use App\Services\Import\StatementReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Banka ekstresi içe aktarma: önce önizleme (dosya saklanmaz), sonra
 * kullanıcının onayladığı satırların yazılması (ADR 0009, ADR 0020).
 */
class ImportController extends Controller
{
    /**
     * Dosyayı (CSV, Excel ya da PDF) çözer; sütun eşlemesini ve nereden geldiğini
     * (`template`), her satırın tarih/tutar/türünü, hatalarını, hesapta zaten
     * var olup olmadığını (`duplicate`, `duplicate_reason`) ve önerilen kategoriyi döner.
     * PDF kart ekstresinde dönem borcu bulunursa satırlarla karşılaştırılır (`statement`).
     *
     * Satır hataları: `columns_missing`, `date_invalid`, `amount_invalid`, `amount_zero`.
     *
     * Sunucu aynı anda sınırlı sayıda dosya ayrıştırır (ADR 0031). Kota doluysa
     * 503 döner; `Retry-After` başlığındaki saniye kadar sonra yeniden denenmelidir.
     *
     * Dosya sınırları: CSV en fazla 2 MB, kayıt başına 4096 bayt, 50 sütun; Excel (.xlsx)
     * en fazla 4 MB, ilk görünür sayfa okunur, eski .xls ve parolalı dosya okunmaz; PDF en fazla
     * 4 MB ve 50 sayfa, şifreli ya da taranmış PDF okunmaz. İlk 2000 veri satırından
     * sonrası okunmaz (`truncated`).
     */
    public function preview(PreviewImportRequest $request, StatementReader $reader, ImportPreview $preview): JsonResponse
    {
        $account = Account::findOrFail($request->integer('account_id'));
        $mapping = $request->safe()->only(['date_column', 'description_column', 'amount_column', 'debit_column', 'credit_column', 'invert']);

        try {
            $result = $reader->read((string) file_get_contents($request->file('file')->getRealPath()), $account, $mapping);
        } catch (InvalidStatementFile $e) {
            throw ValidationException::withMessages(['file' => self::message($e->reason)]);
        }

        $asOf = $preview->asOf($account);

        return response()->json(['data' => new ImportPreviewResource([
            ...$result,
            'as_of' => $asOf,
            'currency' => $account->currency,
            'rows' => $preview->annotate($account, $result['rows']),
        ])]);
    }

    /**
     * Onaylanan satırları yazar. Aynı isteğin tekrarına karşı `Idempotency-Key` desteklenir.
     * Düzenli kuralın yazdığı kayıt bankada farklı tutardaysa (`recurring`), `recurring_updates` ile
     * yeni işlem yazmak yerine o kaydın tutarı düzeltilir.
     * `template` verilirse kullanılan sütun eşlemesi öğrenilir. `as_of` verilir ve
     * önizlemeden sonra hesaba aynı satırlardan biri eklenmişse 409 `import_stale`
     * döner, hiçbir şey yazılmaz; dosya yeniden önizlenmelidir.
     */
    public function store(StoreImportRequest $request, ImportTransactions $import): JsonResponse
    {
        $updates = $request->validated('recurring_updates') ?? [];
        $count = $import->handle($request->user()->id, $request->integer('account_id'), $request->validated('rows') ?? [], $request->validated('template'), $request->validated('as_of'), $updates);

        return response()->json([
            'message' => __(':count işlem içe aktarıldı.', ['count' => $count]),
            'data' => ['imported' => $count, 'updated' => count($updates)],
        ], 201);
    }

    /** Dosya hatasının kullanıcıya gösterilen iletisi (web arayüzü de kullanır). */
    public static function message(string $reason): string
    {
        return match ($reason) {
            InvalidStatementFile::BINARY => __('Dosya tanınmadı. Bankanızın CSV, Excel (.xlsx) ya da PDF ekstresini yükleyin.'),
            InvalidStatementFile::XLSX_LEGACY => __("Dosya eski Excel (.xls) biçiminde ya da parolalı. Excel'in \"Farklı Kaydet\" komutuyla parolasız .xlsx ya da CSV olarak kaydedip yükleyin."),
            InvalidStatementFile::XLSX_TOO_LARGE => __('Excel dosyası açıldığında çok büyük.'),
            InvalidStatementFile::XLSX_NO_SHEET => __('Excel dosyasında okunacak bir sayfa yok.'),
            InvalidStatementFile::XLSX_UNREADABLE => __('Excel dosyası okunamadı. Dosya bozuk ya da .xlsx değil.'),
            InvalidStatementFile::LINE_TOO_LONG => __('Dosyada çok uzun bir satır var (en fazla :max bayt). Kapanmamış bir tırnak işareti olabilir.', ['max' => StatementParser::MAX_LINE_BYTES]),
            InvalidStatementFile::TOO_MANY_COLUMNS => __('Dosyada çok fazla sütun var (en fazla :max).', ['max' => StatementParser::MAX_COLUMNS]),
            InvalidStatementFile::CSV_TOO_LARGE => __('CSV dosyası en fazla 2 MB olabilir.'),
            InvalidStatementFile::PDF_ENCRYPTED => __('PDF parolalı. Bankanızdan parolasız ekstre indirin.'),
            InvalidStatementFile::PDF_TOO_MANY_PAGES => __('PDF en fazla :max sayfa olabilir.', ['max' => PdfStatementExtractor::MAX_PAGES]),
            InvalidStatementFile::PDF_TOO_COMPLEX => __('PDF okunamayacak kadar büyük ya da karmaşık.'),
            InvalidStatementFile::PDF_UNAVAILABLE => __('Bu sunucuda PDF okunamıyor. Bankanızın CSV ya da Excel (.xlsx) ekstresini yükleyin.'),
            InvalidStatementFile::PDF_NO_TEXT => __('PDF içinde metin yok (taranmış görüntü olabilir). Bankanın dijital ekstresini yükleyin.'),
            default => __('PDF okunamadı. Dosya bozuk olabilir.'),
        };
    }
}
