<?php

/*
 * PDF ekstre ayrıştırma alt süreci (ADR 0031). Laravel'i başlatmaz: yalnızca
 * Composer'ın otomatik yükleyicisi ve ayrıştırıcı sınıfları kullanılır.
 *
 * Girdi: stdin'den PDF baytları. Çıktı: stdout'a tek satır JSON:
 *   {"ok":true,"table":[[...]],"summary":{"total_due":int|null,"previous":int|null}}
 *   {"ok":false,"reason":"pdf_unreadable"}
 *
 * Çağıran süreç (SandboxedPdfExtractor) bu süreci bellek, gerçek süre ve
 * çıktı boyutu sınırlarıyla çalıştırır ve çıktıyı doğrulamadan kullanmaz.
 * İlk argüman çıktı sınırıdır (sabit yapılandırma değeri, kullanıcı verisi
 * değil); bu betik de sınırı aşan çıktıyı hiç yazmaz.
 * Burada dosya içeriği hiçbir koşulda stdout'a ya da stderr'e yazılmaz.
 */

use App\Services\Import\InvalidStatementFile;
use App\Services\Import\Pdf\PdfGuard;
use App\Services\Import\Pdf\PdfStatementExtractor;
use App\Services\Import\StatementParser;

require dirname(__DIR__).'/vendor/autoload.php';

// Web sürecindeki Laravel hata işleyicisinin aynısı: uyarı ve bildirimler
// istisnaya dönüşür (ayrıştırıcı uyarı verirse PDF okunamadı sayılır),
// kullanımdan kalkma bildirimleri yok sayılır. Böylece sonuç süreç içi
// ayrıştırmayla aynı kalır ve stderr'e yalnızca ölümcül hatalar düşer.
error_reporting(E_ALL);
set_error_handler(static function (int $level, string $message, string $file = '', int $line = 0): bool {
    if (in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
        return true;
    }
    if ((error_reporting() & $level) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $level, $file, $line);
});

// İstek sınırı 4 MB; fazlası okunmaz.
$limit = 4 * 1024 * 1024;
$maxOutput = max(1024, (int) ($argv[1] ?? 8 * 1024 * 1024));
$bytes = (string) stream_get_contents(STDIN, $limit + 1);

try {
    if (strlen($bytes) > $limit) {
        throw new InvalidStatementFile(InvalidStatementFile::PDF_TOO_COMPLEX);
    }
    ['table' => $table, 'summary' => $summary] = (new PdfStatementExtractor(new PdfGuard, new StatementParser))->extract($bytes);
    unset($bytes);
    $out = json_encode(['ok' => true, 'table' => $table, 'summary' => $summary], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (InvalidStatementFile $e) {
    $out = json_encode(['ok' => false, 'reason' => $e->reason]);
} catch (Throwable) {
    $out = json_encode(['ok' => false, 'reason' => InvalidStatementFile::PDF_UNREADABLE]);
}

if (strlen((string) $out) >= $maxOutput) {
    $out = json_encode(['ok' => false, 'reason' => InvalidStatementFile::PDF_TOO_COMPLEX]);
}

fwrite(STDOUT, $out."\n");
