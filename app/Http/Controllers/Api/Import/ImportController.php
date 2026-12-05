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
use App\Services\Import\StatementParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Banka ekstresi içe aktarma: önce önizleme (dosya saklanmaz), sonra
 * kullanıcının onayladığı satırların yazılması.
 */
class ImportController extends Controller
{
    /**
     * Dosyayı çözer; sütun eşlemesini, her satırın tarih/tutar/türünü, hatalarını,
     * hesapta zaten var olup olmadığını (`duplicate`) ve önerilen kategoriyi döner.
     *
     * Satır hataları: `columns_missing`, `date_invalid`, `amount_invalid`, `amount_zero`.
     *
     * Dosya sınırları: en fazla 2 MB, kayıt başına 4096 bayt, 50 sütun; metin
     * olmayan dosyalar reddedilir; ilk 2000 veri satırından sonrası okunmaz (`truncated`).
     */
    public function preview(PreviewImportRequest $request, StatementParser $parser, ImportPreview $preview): JsonResponse
    {
        $account = Account::findOrFail($request->integer('account_id'));
        $mapping = $request->safe()->only(['date_column', 'description_column', 'amount_column', 'debit_column', 'credit_column', 'invert']);

        try {
            $result = $parser->parse((string) file_get_contents($request->file('file')->getRealPath()), $mapping);
        } catch (InvalidStatementFile $e) {
            throw ValidationException::withMessages(['file' => match ($e->reason) {
                InvalidStatementFile::BINARY => 'Dosya metin biçiminde değil. Bankanızın CSV dışa aktarımını yükleyin.',
                InvalidStatementFile::LINE_TOO_LONG => 'Dosyada çok uzun bir satır var (en fazla '.StatementParser::MAX_LINE_BYTES.' bayt). Kapanmamış bir tırnak işareti olabilir.',
                default => 'Dosyada çok fazla sütun var (en fazla '.StatementParser::MAX_COLUMNS.').',
            }]);
        }

        return response()->json(['data' => new ImportPreviewResource([
            ...$result,
            'currency' => $account->currency,
            'rows' => $preview->annotate($account, $result['rows']),
        ])]);
    }

    /** Onaylanan satırları yazar. Aynı isteğin tekrarına karşı `Idempotency-Key` desteklenir. */
    public function store(StoreImportRequest $request, ImportTransactions $import): JsonResponse
    {
        $count = $import->handle($request->user()->id, $request->integer('account_id'), $request->validated('rows'));

        return response()->json([
            'message' => "{$count} işlem içe aktarıldı.",
            'data' => ['imported' => $count],
        ], 201);
    }
}
