<?php

namespace App\Services\Import;

use RuntimeException;

/** Dosya ekstre olarak çözülemeyecek kadar bozuk ya da sınırları aşıyor. */
class InvalidStatementFile extends RuntimeException
{
    public const BINARY = 'binary';

    public const LINE_TOO_LONG = 'line_too_long';

    public const TOO_MANY_COLUMNS = 'too_many_columns';

    /** PDF olmayan dosya 2 MB'ı geçiyor. */
    public const CSV_TOO_LARGE = 'csv_too_large';

    /** PDF açılamadı (bozuk ya da PDF değil). */
    public const PDF_UNREADABLE = 'pdf_unreadable';

    /** Parolalı/şifreli PDF. */
    public const PDF_ENCRYPTED = 'pdf_encrypted';

    /** Çok fazla akış ya da açıldığında çok büyük (sıkıştırma bombası). */
    public const PDF_TOO_COMPLEX = 'pdf_too_complex';

    public const PDF_TOO_MANY_PAGES = 'pdf_too_many_pages';

    /** Metin yok: taranmış görüntü. */
    public const PDF_NO_TEXT = 'pdf_no_text';

    /** Sunucu PDF'i yalıtılmış süreçte okuyamıyor (proc_open kapalı). */
    public const PDF_UNAVAILABLE = 'pdf_unavailable';

    /** .xlsx açılamadı: ZIP ya da XML bozuk, Excel paketi değil, DOCTYPE içeriyor. */
    public const XLSX_UNREADABLE = 'xlsx_unreadable';

    /** Eski Excel (.xls) ya da parolalı .xlsx (ikisi de OLE kapsayıcısı). */
    public const XLSX_LEGACY = 'xlsx_legacy';

    /** Açıldığında çok büyük ya da çok parçalı (sıkıştırma bombası). */
    public const XLSX_TOO_LARGE = 'xlsx_too_large';

    /** Çalışma kitabında okunacak sayfa yok. */
    public const XLSX_NO_SHEET = 'xlsx_no_sheet';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
