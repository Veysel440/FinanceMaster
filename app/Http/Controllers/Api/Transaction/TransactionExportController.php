<?php

namespace App\Http\Controllers\Api\Transaction;

use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\ExportTransactionRequest;
use App\Services\AuditLogger;
use App\Services\Export\CsvWriter;
use App\Services\Export\TransactionExporter;
use App\Services\Export\XlsxWriter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * İşlem listesini CSV ya da Excel olarak indirir (ADR 0029).
 */
class TransactionExportController extends Controller
{
    /**
     * İşlemleri listedeki filtrelerle dosya olarak indirir; satırlar eskiden
     * yeniye sıralanır, gider eksi tutarla yazılır.
     *
     * Satır sayısı sınırı aşılırsa (varsayılan 100.000) 422 döner: dosya
     * hiçbir zaman sessizce kesilmez. Kullanıcı başına dakikada 6 indirme;
     * her indirme biçim ve satır sayısıyla denetim kaydına yazılır.
     */
    public function __invoke(ExportTransactionRequest $request, TransactionExporter $exporter, AuditLogger $audit): StreamedResponse|BinaryFileResponse
    {
        $user = $request->user();
        $filters = $request->safe()->only(['type', 'category_id', 'account_id', 'project_id', 'q', 'from', 'to']);
        $format = (string) $request->validated('format');
        $max = (int) config('exports.transactions_max_rows', 100000);

        $count = $exporter->count($user->id, $filters);
        if ($count > $max) {
            throw ValidationException::withMessages(['from' => app()->getLocale() === 'en'
                ? sprintf('A file holds at most %s transactions; the selection has %s. Narrow the date range.', number_format($max), number_format($count))
                : sprintf('Dosyaya en fazla %s işlem sığar, seçimde %s işlem var. Tarih aralığını daraltın.', number_format($max, 0, ',', '.'), number_format($count, 0, ',', '.')),
            ]);
        }

        // Aranan metin kişisel veri içerebilir: kayda yalnızca biçim ve sayı.
        $audit->account($user, 'transactions.exported', ['format' => $format, 'rows' => $count]);

        $locale = app()->getLocale();
        $name = ($locale === 'en' ? 'financemaster-transactions-' : 'financemaster-islemler-').now()->format('Y-m-d').'.'.$format;
        $headers = ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff'];
        // Sayım ile okuma arasında eklenen satırlar da sınırı aşamaz.
        $rows = $exporter->rows($user->id, $filters, $max);

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($rows, $locale) {
                $out = fopen('php://output', 'wb');
                if ($out === false) {
                    return;
                }
                (new CsvWriter($locale))->write($out, $rows);
                fclose($out);
            }, $name, ['Content-Type' => 'text/csv; charset=utf-8', ...$headers]);
        }

        // ZIP sonradan yazılamaz: dosya geçici yerde kurulur, gönderilince silinir.
        $path = tempnam(sys_get_temp_dir(), 'fm-xlsx-');
        if ($path === false) {
            abort(500);
        }
        try {
            (new XlsxWriter($locale))->write($path, $rows);
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }

        return response()->download($path, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ...$headers,
        ])->deleteFileAfterSend();
    }
}
