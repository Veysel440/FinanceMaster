<?php

namespace App\Services\Import;

use RuntimeException;

/** Dosya ekstre olarak çözülemeyecek kadar bozuk ya da sınırları aşıyor. */
class InvalidStatementFile extends RuntimeException
{
    public const BINARY = 'binary';

    public const LINE_TOO_LONG = 'line_too_long';

    public const TOO_MANY_COLUMNS = 'too_many_columns';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
