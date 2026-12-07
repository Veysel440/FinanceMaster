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

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
